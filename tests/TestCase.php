<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The compiled Vite manifest (public/build) does not exist in CI / on a
        // fresh checkout. Without this every page-rendering test dies with a
        // ViteManifestNotFoundException (HTTP 500).
        $this->withoutVite();
    }
}
