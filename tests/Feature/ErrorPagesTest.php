<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_route_renders_custom_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('does not exist');
    }
}
