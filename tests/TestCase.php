<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testlar frontend build'iga (public/build/manifest.json) bog'liq bo'lmasin:
        // CI'da PHP job'i `npm run build` dan OLDIN ishlaydi va toza nusxada manifest yo'q.
        $this->withoutVite();
    }
}
