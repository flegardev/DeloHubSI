<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Location;
use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Administracija', 'slug' => 'administracija'],
            ['name' => 'Finance in računovodstvo', 'slug' => 'finance-in-racunovodstvo'],
            ['name' => 'Gostinstvo in turizem', 'slug' => 'gostinstvo-in-turizem'],
            ['name' => 'Informacijska tehnologija', 'slug' => 'informacijska-tehnologija'],
            ['name' => 'Izobraževanje', 'slug' => 'izobrazevanje'],
            ['name' => 'Kreativa in mediji', 'slug' => 'kreativa-in-mediji'],
            ['name' => 'Logistika in transport', 'slug' => 'logistika-in-transport'],
            ['name' => 'Prodaja in trženje', 'slug' => 'prodaja-in-trzenje'],
            ['name' => 'Proizvodnja in tehnika', 'slug' => 'proizvodnja-in-tehnika'],
            ['name' => 'Zdravstvo in nega', 'slug' => 'zdravstvo-in-nega'],
        ];

        $locations = [
            ['name' => 'Celje', 'slug' => 'celje', 'region' => 'Savinjska'],
            ['name' => 'Koper', 'slug' => 'koper', 'region' => 'Obalno-kraška'],
            ['name' => 'Kranj', 'slug' => 'kranj', 'region' => 'Gorenjska'],
            ['name' => 'Ljubljana', 'slug' => 'ljubljana', 'region' => 'Osrednjeslovenska'],
            ['name' => 'Maribor', 'slug' => 'maribor', 'region' => 'Podravska'],
            ['name' => 'Murska Sobota', 'slug' => 'murska-sobota', 'region' => 'Pomurska'],
            ['name' => 'Nova Gorica', 'slug' => 'nova-gorica', 'region' => 'Goriška'],
            ['name' => 'Novo mesto', 'slug' => 'novo-mesto', 'region' => 'Jugovzhodna Slovenija'],
        ];

        $skills = [
            ['name' => 'Docker', 'slug' => 'docker'],
            ['name' => 'Elasticsearch', 'slug' => 'elasticsearch'],
            ['name' => 'Excel', 'slug' => 'excel'],
            ['name' => 'Git', 'slug' => 'git'],
            ['name' => 'JavaScript', 'slug' => 'javascript'],
            ['name' => 'Laravel', 'slug' => 'laravel'],
            ['name' => 'MySQL', 'slug' => 'mysql'],
            ['name' => 'PHP', 'slug' => 'php'],
            ['name' => 'PostgreSQL', 'slug' => 'postgresql'],
            ['name' => 'RabbitMQ', 'slug' => 'rabbitmq'],
            ['name' => 'React', 'slug' => 'react'],
            ['name' => 'Redis', 'slug' => 'redis'],
            ['name' => 'REST API', 'slug' => 'rest-api'],
            ['name' => 'Slovenščina', 'slug' => 'slovenscina'],
            ['name' => 'Storitev za stranke', 'slug' => 'storitev-za-stranke'],
            ['name' => 'Symfony', 'slug' => 'symfony'],
            ['name' => 'TypeScript', 'slug' => 'typescript'],
            ['name' => 'Vue.js', 'slug' => 'vue-js'],
            ['name' => 'Angleščina', 'slug' => 'anglescina'],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(['slug' => $category['slug']], $category);
        }

        foreach ($locations as $location) {
            Location::query()->updateOrCreate(['slug' => $location['slug']], $location);
        }

        foreach ($skills as $skill) {
            Skill::query()->updateOrCreate(['slug' => $skill['slug']], $skill);
        }

        Cache::forget('taxonomies:categories:v1');
        Cache::forget('taxonomies:locations:v1');
        Cache::forget('taxonomies:skills:v1');
    }
}
