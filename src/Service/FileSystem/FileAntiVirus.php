<?php

namespace App\Service\FileSystem;

use App\Exception\InvalidImageException;

class FileAntiVirus implements FileAntiVirusInterface
{
    public const array FORMATS = [
        'JPEG' => 'jpg',
        'PNG' => 'png',
    ];

    /**
     * @return array{content: string, extension: string}
     *
     * @throws InvalidImageException
     */
    #[\Override]
    public function sanitize(string $filePath): array
    {
        foreach (self::FORMATS as $format => $extension) {
            $imagick = new \Imagick();
            try {
                $imagick->readImage($format.':'.$filePath);
                $imagick->autoOrient();
                $imagick->stripImage();
                $imagick->setOption('png:exclude-chunks', 'date,time');
                $imagick->setImageFormat($format);
                $content = $imagick->getImageBlob();
            } catch (\ImagickException) {
                continue;
            } finally {
                $imagick->clear();
            }

            return ['content' => $content, 'extension' => $extension];
        }

        throw new InvalidImageException('The file is not a valid JPEG or PNG image.');
    }
}
