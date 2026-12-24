<?php

namespace App\Uploads;

final readonly class ExtractedText
{
    public function __construct(public string $text, public bool $isTruncated) {}
}
