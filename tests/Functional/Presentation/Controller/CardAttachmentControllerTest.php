<?php

declare(strict_types=1);

namespace App\Tests\Functional\Presentation\Controller;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Domain\Entity\User;
use App\Tests\Factory\CardAttachmentFactory;
use App\Tests\Factory\CardFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Zenstruck\Foundry\Test\Factories;

final class CardAttachmentControllerTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private FilesystemOperator $storage;
    private Card $card;
    private User $member;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $storage = static::getContainer()->get('card_file.storage');
        assert($storage instanceof FilesystemOperator);
        $this->storage = $storage;

        $this->em->beginTransaction();

        $this->card = CardFactory::createOne();
        $this->member = UserFactory::createOne();
        $this->card->getColumn()?->getBoard()->getProject()->addUser($this->member);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testMemberCanUploadFile(): void
    {
        $this->client->loginUser($this->member);

        $this->upload($this->uploadedFile("hello\n", 'notes.txt'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.card-attachments', 'notes.txt');
        self::assertSelectorTextContains('.card-show-right-timeline', 'attached notes.txt');
        $attachments = $this->attachmentsOfCard();
        self::assertCount(1, $attachments);
        self::assertSame('notes.txt', $attachments[0]->getOriginalName());
        self::assertSame($this->member->getId(), $attachments[0]->getAuthor()->getId());
        self::assertTrue($this->storage->fileExists($attachments[0]->getPath()));
    }

    public function testUploadTooLargeCreatesNothing(): void
    {
        $this->client->loginUser($this->member);

        $this->upload(new UploadedFile($this->tempFile(''), 'big.pdf', null, \UPLOAD_ERR_INI_SIZE, true));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.card-attachments .alert-danger', 'File too large (2 MB max).');
        self::assertCount(0, $this->attachmentsOfCard());
    }

    public function testUploadRefusedWhenCardHasTooManyFiles(): void
    {
        CardAttachmentFactory::createMany(CardAttachment::MAX_FILES_PER_CARD, [
            'card' => $this->card,
            'author' => $this->member,
        ]);
        $this->client->loginUser($this->member);

        $this->upload($this->uploadedFile("hello\n", 'notes.txt'));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.card-attachments .alert-danger');
        self::assertCount(CardAttachment::MAX_FILES_PER_CARD, $this->attachmentsOfCard());
    }

    public function testUploadRefusedWhenCardSizeQuotaIsReached(): void
    {
        CardAttachmentFactory::createOne([
            'card' => $this->card,
            'author' => $this->member,
            'size' => CardAttachment::MAX_TOTAL_BYTES_PER_CARD - 3,
        ]);
        $this->client->loginUser($this->member);

        $this->upload($this->uploadedFile("hello\n", 'notes.txt'));

        self::assertSelectorExists('.card-attachments .alert-danger');
        self::assertCount(1, $this->attachmentsOfCard());
    }

    public function testUploadsAreRateLimitedPerUser(): void
    {
        $otherCard = CardFactory::createOne(['column' => $this->card->getColumn()]);
        $this->client->loginUser($this->member);

        $cards = [$this->card, $otherCard];
        for ($i = 0; $i < 30; ++$i) {
            $this->uploadTo($cards[$i % 2], $this->uploadedFile("file {$i}\n", "f{$i}.txt"));
        }
        $this->uploadTo($otherCard, $this->uploadedFile("one more\n", 'extra.txt'));

        self::assertSelectorExists('.card-attachments .alert-danger');
        $total = $this->em->getRepository(CardAttachment::class)->count(['card' => [$this->card, $otherCard]]);
        self::assertSame(30, $total);
    }

    public function testUploadWithInvalidCsrfCreatesNothing(): void
    {
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/cards/' . $this->card->getId() . '/show');

        $this->upload($this->uploadedFile("hello\n", 'notes.txt'), 'bad');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->attachmentsOfCard());
    }

    public function testUploadFormCarriesCsrfToken(): void
    {
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', '/cards/' . $this->card->getId() . '/show');

        self::assertCount(1, $crawler->filter('form[action$="/attachments"] input[name="_token"]'));
    }

    public function testDownloadNameUsesTheValidatedExtension(): void
    {
        $attachment = CardAttachmentFactory::createOne([
            'card' => $this->card,
            'author' => $this->member,
            'originalName' => 'Invoice.js',
            'mimeType' => 'text/plain',
            'path' => 'cards/' . $this->card->getId() . '/stored.txt',
            'size' => 6,
        ]);
        $this->storage->write($attachment->getPath(), "alert\n");
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');

        self::assertResponseIsSuccessful();
        $disposition = (string) $this->client->getResponse()->headers->get('Content-Disposition');
        self::assertStringContainsString('filename=Invoice.txt', $disposition);
        self::assertStringNotContainsString('.js', $disposition);
    }

    public function testUploadStripsInvisibleFormatCharactersFromTheName(): void
    {
        $this->client->loginUser($this->member);

        $this->upload($this->uploadedFile("hello\n", "Invoice\u{202E}fdp.txt"));

        $attachments = $this->attachmentsOfCard();
        self::assertCount(1, $attachments);
        self::assertSame('Invoicefdp.txt', $attachments[0]->getOriginalName());
    }

    public function testDownloadOfSoftDeletedCardReturns404(): void
    {
        $attachment = $this->storedAttachment('%PDF-1.4 fake', 'spec.pdf', 'application/pdf');
        $id = $attachment->getId();
        $this->card->setDeletedAt(new \DateTimeImmutable());
        $this->em->flush();
        $this->em->clear();
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $id . '/download');

        self::assertResponseStatusCodeSame(404);
    }

    public function testNonMemberGets403OnUploadDownloadDelete(): void
    {
        $attachment = $this->storedAttachment("hello\n", 'a.txt', 'text/plain');
        $this->client->loginUser(UserFactory::createOne());

        $this->upload($this->uploadedFile("hello\n", 'notes.txt'));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/attachments/' . $attachment->getId() . '/delete', [
            '_token' => 'irrelevant',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->attachmentsOfCard());
    }

    public function testDownloadStreamsPdfAsAttachment(): void
    {
        $attachment = $this->storedAttachment('%PDF-1.4 fake', 'spec.pdf', 'application/pdf');
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('%PDF-1.4 fake', $this->client->getInternalResponse()->getContent());
    }

    public function testDownloadServesImageInline(): void
    {
        $attachment = $this->storedAttachment('png-bytes', 'photo.png', 'image/png');
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith(
            'inline;',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
    }

    public function testDownloadHandlesNonAsciiName(): void
    {
        $attachment = $this->storedAttachment('%PDF-1.4 fake', 'Devis été "final".pdf', 'application/pdf');
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');

        self::assertResponseIsSuccessful();
        $disposition = (string) $this->client->getResponse()->headers->get('Content-Disposition');
        self::assertStringContainsString("filename*=utf-8''", $disposition);
        self::assertStringContainsString('filename="Devis ete final.pdf"', $disposition);
    }

    public function testDownloadMissingFileReturns404(): void
    {
        $attachment = CardAttachmentFactory::createOne(['card' => $this->card, 'author' => $this->member]);
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/attachments/' . $attachment->getId() . '/download');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAuthorCanDelete(): void
    {
        $attachment = $this->storedAttachment("hello\n", 'a.txt', 'text/plain');
        $path = $attachment->getPath();
        $this->client->loginUser($this->member);

        $this->delete($attachment);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->attachmentsOfCard());
        self::assertFalse($this->storage->fileExists($path));
    }

    public function testOtherMemberCannotDelete(): void
    {
        $attachment = $this->storedAttachment("hello\n", 'a.txt', 'text/plain');
        $other = UserFactory::createOne();
        $this->card->getColumn()?->getBoard()->getProject()->addUser($other);
        $this->em->flush();
        $this->client->loginUser($other);

        $crawler = $this->client->request('GET', '/cards/' . $this->card->getId() . '/show');
        self::assertCount(0, $crawler->filter('form[action$="/delete"][action*="/attachments/"]'));

        $this->client->request('POST', '/attachments/' . $attachment->getId() . '/delete', [
            '_token' => $this->csrfTokenInCurrentSession('delete_attachment' . $attachment->getId()),
        ]);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->attachmentsOfCard());
    }

    public function testAdminCanDelete(): void
    {
        $attachment = $this->storedAttachment("hello\n", 'a.txt', 'text/plain');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->delete($attachment);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->attachmentsOfCard());
    }

    public function testDeleteWithInvalidCsrfDoesNothing(): void
    {
        $attachment = $this->storedAttachment("hello\n", 'a.txt', 'text/plain');
        $this->client->loginUser($this->member);

        $this->client->request('POST', '/attachments/' . $attachment->getId() . '/delete', ['_token' => 'bad']);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->attachmentsOfCard());
    }

    private function upload(UploadedFile $file, ?string $token = null): void
    {
        $this->uploadTo($this->card, $file, $token);
    }

    private function uploadTo(Card $card, UploadedFile $file, ?string $token = null): void
    {
        if ($token === null) {
            // Any request first, so the browser has a session to hold the token.
            $this->client->request('GET', '/cards/' . $card->getId() . '/show');
        }
        $this->client->request('POST', '/cards/' . $card->getId() . '/attachments', [
            '_token' => $token ?? $this->csrfTokenInCurrentSession('upload_attachment' . $card->getId()),
        ], ['file' => $file]);
    }

    private function delete(CardAttachment $attachment): void
    {
        // Load the modal first so the CSRF token is generated in the session.
        $crawler = $this->client->request('GET', '/cards/' . $this->card->getId() . '/show');
        $form = $crawler->filter(\sprintf('form[action$="/attachments/%d/delete"]', $attachment->getId()));
        self::assertCount(1, $form, 'delete form not rendered');

        $this->client->submit($form->form());
    }

    /**
     * Generates a CSRF token in the browser's current session, for forms the
     * user is not shown (to prove the server-side check, not the template).
     */
    private function csrfTokenInCurrentSession(string $tokenId): string
    {
        $session = $this->client->getRequest()->getSession();
        $request = new Request();
        $request->setSession($session);

        $requestStack = static::getContainer()->get(RequestStack::class);
        assert($requestStack instanceof RequestStack);
        $tokenManager = static::getContainer()->get(CsrfTokenManagerInterface::class);
        assert($tokenManager instanceof CsrfTokenManagerInterface);

        $requestStack->push($request);
        $token = $tokenManager->getToken($tokenId)->getValue();
        $session->save();
        $requestStack->pop();

        return $token;
    }

    private function storedAttachment(string $content, string $name, string $mimeType): CardAttachment
    {
        $attachment = CardAttachmentFactory::createOne([
            'card' => $this->card,
            'author' => $this->member,
            'originalName' => $name,
            'mimeType' => $mimeType,
            'size' => \strlen($content),
        ]);
        $this->storage->write($attachment->getPath(), $content);

        return $attachment;
    }

    /**
     * @return list<CardAttachment>
     */
    private function attachmentsOfCard(): array
    {
        return $this->em->getRepository(CardAttachment::class)->findBy(['card' => $this->card]);
    }

    private function uploadedFile(string $content, string $name): UploadedFile
    {
        return new UploadedFile($this->tempFile($content), $name, null, null, true);
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return $path;
    }
}
