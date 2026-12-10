<?php

declare(strict_types=1);

namespace App\Presentation\Controller;

use App\Application\Exception\InvalidAttachmentException;
use App\Application\Security\CardVoter;
use App\Application\Service\ActivityService;
use App\Application\Service\CardAttachmentManager;
use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Domain\Entity\User;
use Doctrine\ORM\EntityNotFoundException;
use League\Flysystem\FilesystemException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\String\u;

#[IsGranted('ROLE_USER')]
class CardAttachmentController extends AbstractController
{
    public function __construct(
        private readonly CardAttachmentManager $attachmentManager,
        private readonly ActivityService $activityService,
    ) {
    }

    #[Route('/cards/{id}/attachments', name: 'app_attachment_upload', methods: ['POST'])]
    public function upload(Request $request, Card $card, RateLimiterFactoryInterface $attachmentUploadLimiter): Response
    {
        $this->denyAccessUnlessGranted(CardVoter::VIEW, $card);

        if (!$this->isCsrfTokenValid('upload_attachment' . $card->getId(), $request->request->getString('_token'))) {
            return $this->renderShowModal($card, InvalidAttachmentException::UPLOAD_FAILED);
        }

        /** @var User $user */
        $user = $this->getUser();

        if (!$attachmentUploadLimiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
            return $this->renderShowModal($card, InvalidAttachmentException::TOO_MANY_UPLOADS);
        }

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->renderShowModal($card, InvalidAttachmentException::UPLOAD_FAILED);
        }

        try {
            $this->attachmentManager->upload($card, $file, $user);
        } catch (InvalidAttachmentException $e) {
            return $this->renderShowModal($card, $e->getTranslationKey());
        }

        return $this->renderShowModal($card);
    }

    #[Route('/attachments/{id}/download', name: 'app_attachment_download', methods: ['GET'])]
    public function download(CardAttachment $attachment): StreamedResponse
    {
        $this->denyAccessUnlessGranted(CardVoter::VIEW, $this->activeCard($attachment));

        try {
            $stream = $this->attachmentManager->readStream($attachment);
        } catch (FilesystemException $e) {
            throw $this->createNotFoundException('Attachment file not found.', $e);
        }

        $disposition = HeaderUtils::makeDisposition(
            $attachment->isImage() ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $attachment->getDownloadName(),
            $this->asciiFallback($attachment->getDownloadName()),
        );

        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => $attachment->getMimeType(),
            'Content-Length' => (string) $attachment->getSize(),
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/attachments/{id}/delete', name: 'app_attachment_delete', methods: ['POST'])]
    public function delete(Request $request, CardAttachment $attachment): Response
    {
        $card = $this->activeCard($attachment);
        $this->denyAccessUnlessGranted(CardVoter::VIEW, $card);

        $token = $request->request->getString('_token');

        if ($this->isCsrfTokenValid('delete_attachment' . $attachment->getId(), $token)) {
            /** @var User $user */
            $user = $this->getUser();

            if ($attachment->getAuthor() === $user || $this->isGranted('ROLE_ADMIN')) {
                $this->attachmentManager->delete($attachment);
            }
        }

        return $this->renderShowModal($card);
    }

    /**
     * The attachment's card, or a 404 when it has been soft-deleted (the
     * softdeleteable filter then makes the card proxy unloadable).
     */
    private function activeCard(CardAttachment $attachment): Card
    {
        try {
            $card = $attachment->getCard();
            if ($card->getDeletedAt() !== null) {
                throw $this->createNotFoundException('Card not found.');
            }
        } catch (EntityNotFoundException $e) {
            throw $this->createNotFoundException('Card not found.', $e);
        }

        return $card;
    }

    private function renderShowModal(Card $card, ?string $attachmentError = null): Response
    {
        return $this->render('@App/cards/_show_modal.html.twig', [
            'card' => $card,
            'timeline' => $this->activityService->getCardTimeline($card),
            'attachmentError' => $attachmentError,
        ]);
    }

    /**
     * ASCII-only filename for the Content-Disposition fallback parameter.
     */
    private function asciiFallback(string $filename): string
    {
        $ascii = u($filename)->ascii()->toString();

        return (string) preg_replace('#[/\\\\%"]#', '', $ascii);
    }
}
