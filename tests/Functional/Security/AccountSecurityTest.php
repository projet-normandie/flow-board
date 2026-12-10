<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Domain\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

final class AccountSecurityTest extends WebTestCase
{
    use Factories;

    private const string PASSWORD = 'FlowBoard2026!';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testAdminCannotAccessUserCrud(): void
    {
        $target = UserFactory::createOne();
        $this->client->loginUser($this->admin());

        $this->client->request('GET', '/admin/user');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', sprintf('/admin/user/%d/edit', $target->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testSuperAdminCanAccessUserCrud(): void
    {
        $superAdmin = UserFactory::new()->asSuperAdmin()->with(['email' => $this->uniqueEmail()])->create();
        $this->client->loginUser($superAdmin);

        $this->client->request('GET', '/admin/user');

        self::assertResponseIsSuccessful();
    }

    public function testDisabledUserCannotLogIn(): void
    {
        $user = UserFactory::createOne(['enabled' => false]);

        $this->submitLogin($user->getEmail(), self::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testDisabledUserIsLoggedOutOnNextRequest(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->disable($user);
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testDisabledUserDoesNotReceiveResetEmail(): void
    {
        $user = UserFactory::createOne(['enabled' => false]);

        $this->requestReset($user->getEmail());

        self::assertEmailCount(0);
        self::assertQueuedEmailCount(0);
        self::assertNull($this->reloaded($user)->getResetPasswordSelector());
    }

    public function testEnabledUserReceivesResetEmail(): void
    {
        $user = UserFactory::createOne();

        $this->requestReset($user->getEmail());

        // Sent right away, never queued: the queue would store the token in clear.
        self::assertQueuedEmailCount(0);
        self::assertEmailCount(1);
    }

    public function testLoginIsThrottledAfterRepeatedFailures(): void
    {
        $user = UserFactory::createOne();

        for ($i = 0; $i < 5; ++$i) {
            $this->submitLogin($user->getEmail(), 'wrong-password');
        }
        $this->submitLogin($user->getEmail(), self::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testResetRequestIsRateLimited(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->requestReset($this->uniqueEmail());
            self::assertResponseRedirects('/reset-password/check-email');
        }

        $this->requestReset($this->uniqueEmail());

        self::assertResponseRedirects('/reset-password');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');
    }

    public function testWrongCurrentPasswordAttemptsAreLimited(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        for ($i = 0; $i < 5; ++$i) {
            $this->changePassword('wrong-password', 'NewPassword2026!');
        }
        $this->changePassword(self::PASSWORD, 'NewPassword2026!');

        self::assertSame(
            $user->getPassword(),
            $this->reloaded($user)->getPassword(),
            'The password must not change once the attempt limit is reached.',
        );
    }

    public function testResetRequestForUnknownEmailLooksLikeAKnownOne(): void
    {
        $known = UserFactory::createOne();

        $this->requestReset($known->getEmail());
        self::assertResponseRedirects('/reset-password/check-email');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $knownPage = (string) $this->client->getResponse()->getContent();

        $this->client->getCookieJar()->clear();
        $this->requestReset($this->uniqueEmail());
        self::assertResponseRedirects('/reset-password/check-email');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $unknownPage = (string) $this->client->getResponse()->getContent();

        self::assertSame(
            $this->mainContent($knownPage),
            $this->mainContent($unknownPage),
            'The check-email page must not reveal whether the account exists.',
        );
    }

    public function testProfilePasswordChangeInvalidatesPendingResetLink(): void
    {
        $user = UserFactory::createOne();
        $this->requestReset($user->getEmail());
        self::assertNotNull($this->reloaded($user)->getResetPasswordSelector());

        $this->client->loginUser($this->reloaded($user));
        $this->changePassword(self::PASSWORD, 'NewPassword2026!');

        self::assertNull($this->reloaded($user)->getResetPasswordSelector());
    }

    public function testAuditListIsReservedToSuperAdmins(): void
    {
        $this->client->loginUser($this->admin());
        $this->client->request('GET', '/audit');
        self::assertResponseStatusCodeSame(403);

        $superAdmin = UserFactory::new()->asSuperAdmin()->with(['email' => $this->uniqueEmail()])->create();
        $this->client->loginUser($superAdmin);
        $this->client->request('GET', '/audit');
        self::assertResponseIsSuccessful();
    }

    public function testEmailChangeRequiresCurrentPassword(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        $newEmail = $this->uniqueEmail();

        $this->updateProfile($user->getFullName(), $newEmail, '');
        self::assertResponseStatusCodeSame(422);
        self::assertSame($user->getEmail(), $this->reloaded($user)->getEmail());

        $this->updateProfile($user->getFullName(), $newEmail, 'wrong-password');
        self::assertResponseStatusCodeSame(422);
        self::assertSame($user->getEmail(), $this->reloaded($user)->getEmail());

        $this->updateProfile($user->getFullName(), $newEmail, self::PASSWORD);
        self::assertResponseRedirects('/profile');
        self::assertSame($newEmail, $this->reloaded($user)->getEmail());
    }

    public function testFailedEmailChangeKeepsTheSession(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->updateProfile($user->getFullName(), $this->uniqueEmail(), 'wrong-password');
        $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
    }

    public function testNameChangeDoesNotRequirePassword(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->updateProfile('Renamed User', $user->getEmail(), '');

        self::assertResponseRedirects('/profile');
        self::assertSame('Renamed User', $this->reloaded($user)->getFullName());
    }

    public function testEmailChangeIsValidated(): void
    {
        $user = UserFactory::createOne();
        $taken = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->updateProfile($user->getFullName(), $taken->getEmail(), self::PASSWORD);
        self::assertResponseStatusCodeSame(422);

        $this->updateProfile($user->getFullName(), 'not-an-email', self::PASSWORD);
        self::assertResponseStatusCodeSame(422);

        self::assertSame($user->getEmail(), $this->reloaded($user)->getEmail());
    }

    public function testEmailChangeInvalidatesPendingResetLink(): void
    {
        $user = UserFactory::createOne();
        $this->requestReset($user->getEmail());
        self::assertNotNull($this->reloaded($user)->getResetPasswordSelector());

        $this->client->loginUser($this->reloaded($user));
        $this->updateProfile($user->getFullName(), $this->uniqueEmail(), self::PASSWORD);

        self::assertNull($this->reloaded($user)->getResetPasswordSelector());
    }

    private function updateProfile(string $fullName, string $email, string $currentPassword): void
    {
        $crawler = $this->client->request('GET', '/profile');
        $form = $crawler->filter('form[action$="/profile"]')->form();
        $form['profile_info_form[fullName]'] = $fullName;
        $form['profile_info_form[email]'] = $email;
        $form['profile_info_form[currentPassword]'] = $currentPassword;
        $this->client->submit($form);
    }

    public function testRememberMeSessionMustReenterPasswordForAdmin(): void
    {
        $admin = $this->admin();
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->filter('form')->form([
            '_username' => $admin->getEmail(),
            '_password' => self::PASSWORD,
            '_remember_me' => true,
        ]);
        $this->client->submit($form);
        $rememberMe = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($rememberMe, 'Remember-me cookie expected.');

        // New browser session: only the remember-me cookie is left.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($rememberMe);

        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/project');
        self::assertResponseRedirects('/login');
    }

    public function testFullyAuthenticatedAdminReachesTheBackOffice(): void
    {
        $this->client->loginUser($this->admin());

        $this->client->request('GET', '/admin/project');

        self::assertResponseIsSuccessful();
    }

    private function mainContent(string $html): string
    {
        $crawler = new Crawler($html);

        return trim($crawler->filter('main')->count() > 0 ? $crawler->filter('main')->text() : $crawler->filter('body')->text());
    }

    private function admin(): User
    {
        return UserFactory::new()->asAdmin()->with(['email' => $this->uniqueEmail()])->create();
    }

    private function uniqueEmail(): string
    {
        return sprintf('user-%s@example.test', bin2hex(random_bytes(6)));
    }

    private function submitLogin(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->filter('form')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }

    private function requestReset(string $email): void
    {
        $crawler = $this->client->request('GET', '/reset-password');
        $form = $crawler->filter('form')->form();
        $emailField = $crawler->filter('form input[type="email"]')->attr('name');
        assert(is_string($emailField));
        $form[$emailField] = $email;
        $this->client->submit($form);
    }

    private function changePassword(string $current, string $new): void
    {
        $crawler = $this->client->request('GET', '/profile');
        $form = $crawler->filter(sprintf('form[action$="%s"]', '/profile/password'))->form();
        $form['profile_password_form[currentPassword]'] = $current;
        $form['profile_password_form[plainPassword][first]'] = $new;
        $form['profile_password_form[plainPassword][second]'] = $new;
        $this->client->submit($form);
    }

    private function disable(User $user): void
    {
        $managed = $this->reloaded($user);
        $managed->setEnabled(false);
        $this->em->flush();
    }

    private function reloaded(User $user): User
    {
        $this->em->clear();
        $fresh = $this->em->find(User::class, $user->getId());
        assert($fresh instanceof User);

        return $fresh;
    }
}
