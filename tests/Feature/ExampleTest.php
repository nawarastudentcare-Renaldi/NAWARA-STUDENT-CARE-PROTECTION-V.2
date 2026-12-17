<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_public_homepage_shows_landing_page_before_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Setiap Anak Berharga, Setiap Suara Bermakna.')
            ->assertSee('SMP Islam Al Azhar 52 Bengkulu')
            ->assertSee('/login');
    }
}
