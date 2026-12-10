<?php

namespace App\Tools;

abstract class Helper
{
    public static function loadJsonFile(string $jsonFilePath): ?\Generator
    {
        try {
            yield from json_decode(
                file_get_contents($jsonFilePath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\Throwable) {
            return null;
        }
    }
}
