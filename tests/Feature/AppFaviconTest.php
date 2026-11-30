<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppFaviconTest extends TestCase
{
    public function test_app_layout_uses_a_versioned_png_favicon(): void
    {
        $faviconPath = public_path('favicon.png');
        $this->assertFileExists($faviconPath);

        $image = getimagesize($faviconPath);
        $this->assertIsArray($image);
        $this->assertSame([32, 32], [$image[0], $image[1]]);
        $this->assertSame('image/png', $image['mime']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('rel="icon" type="image/png" sizes="32x32"', false)
            ->assertSee(asset('favicon.png').'?v='.filemtime($faviconPath), false);
    }
}
