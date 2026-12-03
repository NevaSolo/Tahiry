<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Catalogue : nécessaire dans tous les environnements
        $this->call(CatalogueSeeder::class);

        // Aide en ligne : articles de départ (jamais écrasés une fois modifiés)
        $this->call(AideSeeder::class);

        // Données fictives : uniquement en développement et en test
        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoSeeder::class);
        }
    }
}
