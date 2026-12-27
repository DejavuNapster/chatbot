<?php

namespace App\Ai\Tools;

use App\Browser\ActionKind;
use App\Browser\SiteAddress;
use App\Models\BrowserAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class OpenSite extends BrowserTool
{
    public function name(): string
    {
        return 'buka_situs';
    }

    public function description(): string
    {
        return 'Buka alamat web di jendela browser pengguna, lalu terima isi halamannya. Situs yang belum diizinkan ditanyakan dulu ke pengguna lewat tombol.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['alamat' => $schema->string()->description('Alamat lengkap, misalnya https://contoh.com/produk')->required()];
    }

    protected function draft(Request $request): BrowserAction
    {
        $address = SiteAddress::from(is_string($request['alamat'] ?? null) ? $request['alamat'] : '');
        $isAllowed = $this->turn->allows($address->url);
        // Alamatnya sendiri bisa membawa data keluar.
        $isSecret = $this->turn->files->isSecret();

        return new BrowserAction([
            'kind' => ActionKind::Open,
            'asks' => match (true) {
                ! $isAllowed => BrowserAction::ASKS_SITE,
                $isSecret => BrowserAction::ASKS_ACTION,
                default => null,
            },
            'reason' => $isSecret ? 'Percakapan ini memuat data khusus model lokal. Pastikan alamatnya tidak membawa data itu.' : null,
            'site' => $address->host,
            'url' => $address->url,
        ]);
    }
}
