<?php

declare(strict_types=1);

namespace Igniter\Main\Classes;

use Carbon\Carbon;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Support\RequestCache;
use Igniter\System\Models\Settings;

class MediaItem
{
    public const string TYPE_FILE = 'file';

    public const string TYPE_FOLDER = 'folder';

    public const string FILE_TYPE_IMAGE = 'image';

    public const string FILE_TYPE_DOCUMENT = 'document';

    public const string FILE_TYPE_VIDEO = 'video';

    public const string FILE_TYPE_AUDIO = 'audio';

    /** The item basename. */
    public string $name;

    /** The item path relative to the Library root. */
    public string $path;

    /** The item file type. ex. image, audio, video */
    public ?string $fileType = null;

    public function __construct(
        string $path,
        public ?int $size,
        /** The last modification time (Unix timestamp). */
        public ?int $lastModified,
        /** The item type. ex. file or folder */
        public string $type,
        /** Specifies the public URL of the item. */
        public ?string $publicUrl,
    ) {
        $this->name = basename($path);
        $this->path = $path;
        $this->fileType = $this->getFileType();
    }

    public function isFile(): bool
    {
        return $this->type === self::TYPE_FILE;
    }

    public function getFileType(): ?string
    {
        // The extension lists come from config (system.assets.media.*Extensions), read once per request.
        [$imageExtensions, $audioExtensions, $videoExtensions] = RequestCache::instance()->remember(
            'mediaItem.extensions', fn(): array => [
                array_map(strtolower(...), Settings::imageExtensions()),
                array_map(strtolower(...), Settings::audioExtensions()),
                array_map(strtolower(...), Settings::videoExtensions()),
            ],
        );

        $extension = pathinfo($this->path, PATHINFO_EXTENSION);
        if (empty($extension)) {
            return null;
        }

        if (in_array($extension, $imageExtensions)) {
            return self::FILE_TYPE_IMAGE;
        }

        if (in_array($extension, $audioExtensions)) {
            return self::FILE_TYPE_AUDIO;
        }

        if (in_array($extension, $videoExtensions)) {
            return self::FILE_TYPE_VIDEO;
        }

        return self::FILE_TYPE_DOCUMENT;
    }

    /**
     * Returns the item size as string.
     */
    public function sizeToString(): string
    {
        return $this->type === self::TYPE_FILE
            ? File::sizeToString($this->size)
            : $this->size.' '.trans('igniter::main.media_manager.text_items');
    }

    /**
     * Returns the item last modification date as string.
     */
    public function lastModifiedAsString(): ?string
    {
        if (!($date = $this->lastModified)) {
            return null;
        }

        return Carbon::createFromTimestamp($date)->toFormattedDateString();
    }
}
