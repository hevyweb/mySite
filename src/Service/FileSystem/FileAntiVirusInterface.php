<?php

namespace App\Service\FileSystem;

use App\Exception\InvalidImageException;

interface FileAntiVirusInterface
{
    /**
     * @return array{content: string, extension: string}
     *
     * @throws InvalidImageException
     */
    public function sanitize(string $filePath): array;
}
