<?php

declare(strict_types=1);

namespace App\Presentation\Controller;

use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\LoginHistoryRepository;
use App\Presentation\Form\ProfileInfoFormType;
use App\Presentation\Form\ProfilePasswordFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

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
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $infoForm = $this->createForm(ProfileInfoFormType::class, $user, [
            'action' => $this->generateUrl('app_profile_info'),
        ]);
        $infoForm->handleRequest($request);

        if ($infoForm->isSubmitted() && $infoForm->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'profile.flash.info_updated');

            return $this->redirectToRoute('app_profile');
        }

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
}
