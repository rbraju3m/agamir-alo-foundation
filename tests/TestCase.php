<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The roles and starting lists are seeded once with the tables. Each test is rolled back to that. */
    protected bool $seed = true;
}
