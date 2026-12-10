<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Entity\Trait\TimestampableTrait;
use App\Infrastructure\Doctrine\Repository\CardAttachmentRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CardAttachmentRepository::class)]
#[ORM\HasLifecycleCallbacks]
class CardAttachment
{
    use TimestampableTrait;

    public const string MAX_SIZE = '2M';

    /** Per-card quotas, so one card cannot be used to fill the disk. */
    public const int MAX_FILES_PER_CARD = 20;
    public const int MAX_TOTAL_BYTES_PER_CARD = 50 * 1024 * 1024;

    /**
     * Allowed MIME types (as detected from the file content) => accepted extensions.
     * The first extension is the default one used for storage.
     *
     * @var array<string, list<string>>
     */
    public const array ALLOWED_TYPES = [
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.ms-powerpoint' => ['ppt'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'application/vnd.oasis.opendocument.presentation' => ['odp'],
        'text/plain' => ['txt', 'csv', 'md'],
        'text/csv' => ['csv'],
        'text/markdown' => ['md'],
        'application/zip' => ['zip'],
    ];

    private const array IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 255, unique: true)]
    private string $path;

    #[ORM\Column(length: 127)]
    private string $mimeType;

    #[ORM\Column]
    private int $size;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $author;

    #[ORM\ManyToOne(targetEntity: Card::class, inversedBy: 'attachments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Card $card;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    /**
     * Name served on download and shown in the card: the original base name with
     * the extension of the stored file, i.e. the one validated against the content.
     * An upload named "invoice.js" detected as text is served as "invoice.txt".
     */
    public function getDownloadName(): string
    {
        $base = self::stripUnsafeCharacters(pathinfo($this->originalName, \PATHINFO_FILENAME));
        $extension = pathinfo($this->path, \PATHINFO_EXTENSION);

        return (trim($base) !== '' ? $base : 'file') . ($extension !== '' ? '.' . $extension : '');
    }

    /**
     * Removes control characters (they would break the Content-Disposition header)
     * and invisible format characters such as right-to-left overrides, which can
     * disguise an extension ("invoice\u{202E}fdp.js" displays as "invoicesj.pdf").
     */
    public static function stripUnsafeCharacters(string $name): string
    {
        return (string) preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name);
    }

    public function setOriginalName(string $originalName): static
    {
        $this->originalName = $originalName;

        return $this;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function setMimeType(string $mimeType): static
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function setSize(int $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function setAuthor(User $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getCard(): Card
    {
        return $this->card;
    }

    public function setCard(Card $card): static
    {
        $this->card = $card;

        return $this;
    }

    public function isImage(): bool
    {
        return \in_array($this->mimeType, self::IMAGE_TYPES, true);
    }
}
