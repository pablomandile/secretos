<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Los tests de PHP no dependen del build del frontend: sin esto, cualquier
        // test que renderice app.blade.php (@vite) falla en CI, donde no hay
        // public/build/manifest.json.
        $this->withoutVite();
    }
}
