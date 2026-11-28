<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Seed roles + permissions after each RefreshDatabase migration. */
    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;
}
