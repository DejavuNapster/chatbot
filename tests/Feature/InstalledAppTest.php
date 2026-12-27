<?php

namespace Tests\Feature;

use App\Files\ProtectedPlaces;
use App\Pc\ChildEnvironment;
use App\Pc\CommandRisk;
use Tests\TestCase;

class InstalledAppTest extends TestCase
{
    public function test_folder_data_terlindungi_dan_tidak_diteruskan_ke_program_lain(): void
    {
        config(['chat.data_folder' => 'E:\\Data Chatbot']);

        $this->assertTrue((new ProtectedPlaces)->covers('E:\\Data Chatbot\\database.sqlite'));
        $this->assertContains(CommandRisk::Secrets, CommandRisk::among([], [], false, 'Get-Content "e:/data chatbot/database.sqlite"'));
        $this->assertFalse(ChildEnvironment::withoutAppSecrets()['CHATBOT_DATA']);
    }
}
