<?php

namespace App\Service;

class StringService
{
    public function generateRandomString(int $length = 12): string
    {
        $charset = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!@#$%^&*-_+=?';

        return $this->stringGenerate($length, $charset);
    }

    public function generateRandomSlug(int $length = 12): string
    {
        $charset = '0123456789abcdefghijklmnopqrstuvwxyz-';

        return $this->stringGenerate($length, $charset);
    }

    private function stringGenerate(int $length, string $charset): string
    {
        $charactersLength = strlen($charset) - 1;
        $randomString = '';
        for ($i = 0; $i < $length; ++$i) {
            $randomString .= $charset[random_int(0, $charactersLength)];
        }

        return $randomString;
    }
}
