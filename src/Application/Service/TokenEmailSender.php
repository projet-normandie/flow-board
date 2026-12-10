<?php

declare(strict_types=1);

namespace App\Application\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends emails that carry a reset or invitation token right away, through the
 * mailer transport instead of the Messenger "async" queue: a queued message is
 * stored in clear in messenger_messages (and in the failed queue on errors),
 * which would expose a usable token to anyone reading the database.
 */
final readonly class TokenEmailSender
{
    public function __construct(
        private TransportInterface $transport,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool false when the transport failed (logged, never thrown)
     */
    public function send(Email $email): bool
    {
        try {
            $this->transport->send($email);

            return true;
        } catch (TransportExceptionInterface $e) {
            // Log the recipient and the error only, never the body (it holds the token).
            $this->logger->error('Unable to send token email to {recipient}: {message}', [
                'recipient' => implode(', ', array_map(static fn (Address $a): string => $a->getAddress(), $email->getTo())),
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
