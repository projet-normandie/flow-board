<?php

declare(strict_types=1);

namespace App\Presentation\Controller;

use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\LoginHistoryRepository;
use App\Presentation\Form\ProfileInfoFormType;
use App\Presentation\Form\ProfilePasswordFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function index(LoginHistoryRepository $loginHistoryRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $infoForm = $this->createForm(ProfileInfoFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_info'),
        ]);

        $passwordForm = $this->createForm(ProfilePasswordFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_password'),
        ]);

        return $this->render('@App/profile/index.html.twig', [
            'infoForm' => $infoForm,
            'passwordForm' => $passwordForm,
            'loginHistories' => $loginHistoryRepository->findByUser($user),
            'activeTab' => 'info',
        ]);
    }

    #[Route('/profile', name: 'app_profile_info', methods: ['POST'])]
    public function updateInfo(
        Request $request,
        EntityManagerInterface $entityManager,
        LoginHistoryRepository $loginHistoryRepository,
        UserPasswordHasherInterface $passwordHasher,
        RateLimiterFactoryInterface $profilePasswordChangeLimiter,
        TranslatorInterface $translator,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $originalEmail = $user->getEmail();

        $infoForm = $this->createForm(ProfileInfoFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_info'),
        ]);
        $infoForm->handleRequest($request);

        if ($infoForm->isSubmitted() && $infoForm->isValid()) {
            $emailChanged = $user->getEmail() !== $originalEmail;
            $error = $emailChanged
                ? $this->checkCurrentPassword($infoForm, $user, $passwordHasher, $profilePasswordChangeLimiter)
                : null;

            if ($error === null) {
                if ($emailChanged) {
                    // A reset link sent to the previous address must not be usable afterwards.
                    $user->setResetPasswordRequest(null, null, null, null);
                }

                $entityManager->flush();

                $this->addFlash('success', 'profile.flash.info_updated');

                return $this->redirectToRoute('app_profile');
            }

            $infoForm->get('currentPassword')->addError(new FormError($translator->trans($error)));
        }

        if ($infoForm->isSubmitted()) {
            // The form wrote the submitted values into the logged-in user: restore them,
            // otherwise the session would keep an email that was never saved.
            $entityManager->refresh($user);
        }

        $passwordForm = $this->createForm(ProfilePasswordFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_password'),
        ]);

        return $this->render('@App/profile/index.html.twig', [
            'infoForm' => $infoForm,
            'passwordForm' => $passwordForm,
            'loginHistories' => $loginHistoryRepository->findByUser($user),
            'activeTab' => 'info',
        ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/profile/password', name: 'app_profile_password', methods: ['POST'])]
    public function updatePassword(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        LoginHistoryRepository $loginHistoryRepository,
        RateLimiterFactoryInterface $profilePasswordChangeLimiter,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $passwordForm = $this->createForm(ProfilePasswordFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_password'),
        ]);
        $passwordForm->handleRequest($request);

        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            /** @var string $currentPassword */
            $currentPassword = $passwordForm->get('currentPassword')->getData();

            // Limits guessing of the current password from a hijacked session.
            $limiter = $profilePasswordChangeLimiter->create($user->getUserIdentifier());
            if ($limiter->consume(0)->getRemainingTokens() <= 0) {
                $this->addFlash('danger', 'profile.flash.too_many_attempts');

                return $this->redirectToRoute('app_profile', ['_fragment' => 'password']);
            }

            if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
                $limiter->consume();
                $this->addFlash('danger', 'profile.flash.wrong_password');

                return $this->redirectToRoute('app_profile', ['_fragment' => 'password']);
            }

            /** @var string $plainPassword */
            $plainPassword = $passwordForm->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            // A reset link sent before the change must not be usable afterwards.
            $user->setResetPasswordRequest(null, null, null, null);

            $entityManager->flush();

            $this->addFlash('success', 'profile.flash.password_updated');

            return $this->redirectToRoute('app_profile', ['_fragment' => 'password']);
        }

        $infoForm = $this->createForm(ProfileInfoFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_info'),
        ]);

        return $this->render('@App/profile/index.html.twig', [
            'infoForm' => $infoForm,
            'passwordForm' => $passwordForm,
            'loginHistories' => $loginHistoryRepository->findByUser($user),
            'activeTab' => 'password',
        ]);
    }

    /**
     * @param FormInterface<User> $form
     *
     * @return string|null translation key of the error, null when the password is correct
     */
    private function checkCurrentPassword(
        FormInterface $form,
        User $user,
        UserPasswordHasherInterface $passwordHasher,
        RateLimiterFactoryInterface $limiterFactory,
    ): ?string {
        $limiter = $limiterFactory->create($user->getUserIdentifier());
        if ($limiter->consume(0)->getRemainingTokens() <= 0) {
            return 'profile.flash.too_many_attempts';
        }

        $currentPassword = $form->get('currentPassword')->getData();
        if (!is_string($currentPassword) || $currentPassword === '') {
            return 'profile.current_password_required';
        }

        if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
            $limiter->consume();

            return 'profile.flash.wrong_password';
        }

        return null;
    }
}
