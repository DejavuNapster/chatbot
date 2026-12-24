<?php

namespace App\Uploads\Readers;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

class PdfReader implements DocumentReader
{
    public function read(string $path): iterable
    {
        $config = new Config;
        $config->setRetainImageContent(false);

        foreach ((new Parser([], $config))->parseFile($path)->getPages() as $page) {
            yield trim($page->getText())."\n\n";
        }
    }
}
