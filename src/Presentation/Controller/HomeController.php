<?php

declare(strict_types=1);

namespace App\Presentation\Controller;

use App\Application\Service\ActivityService;
use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(ProjectRepository $projectRepository, ActivityService $activityService): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $seeAll = $this->isGranted('ROLE_ADMIN');

        return $this->render('@App/home/index.html.twig', [
            'projects' => $seeAll ? $projectRepository->findAll() : $projectRepository->findByUser($user),
            'recentActivity' => $activityService->getRecentActivity($user, $seeAll),
        ]);
    }
}
