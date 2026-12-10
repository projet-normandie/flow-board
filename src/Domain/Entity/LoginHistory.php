<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Entity\Enum\AuthType;
use App\Infrastructure\Doctrine\Repository\LoginHistoryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LoginHistoryRepository::class)]
#[ORM\Table(name: 'login_history')]
class LoginHistory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'loginHistories')]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 45)]
    private string $ipAddress;

    private const int USER_AGENT_MAX_LENGTH = 512;

    #[ORM\Column(length: self::USER_AGENT_MAX_LENGTH)]
    private string $userAgent;

    #[ORM\Column(type: 'string', enumType: AuthType::class)]
    private AuthType $authType;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $ipAddress, string $userAgent, AuthType $authType)
    {
        $this->user = $user;
        $this->ipAddress = $ipAddress;
        // The header is client-controlled: an overlong value must not break the login.
        $this->userAgent = mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);
        $this->authType = $authType;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getIpAddress(): string
    {
        return $this->ipAddress;
    }

    public function getUserAgent(): string
    {
        return $this->userAgent;
    }

    public function getAuthType(): AuthType
    {
        return $this->authType;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
