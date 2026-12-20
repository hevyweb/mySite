<?php

namespace App\Tests\Mock;

use App\Service\FileSystem\FileAntiVirusInterface;
use Psr\Log\LoggerInterface;

class FileAntiVirusMock implements FileAntiVirusInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{content: string, extension: string}
     */
    #[\Override]
    public function sanitize(string $filePath): array
    {
        $this->logger->debug("Sanitizing $filePath");

        return ['content' => '', 'extension' => 'jpg'];
    }
}
