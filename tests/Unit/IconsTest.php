<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Every <x-icon> a page uses is in the built sprite (public/icons.svg): a missing one shows as nothing. */
class IconsTest extends TestCase
{
    public function test_every_icon_the_pages_use_is_in_the_built_icon_file(): void
    {
        $root = dirname(__DIR__, 2);
        $sprite = (string) file_get_contents($root.'/public/icons.svg');
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views'));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            preg_match_all('/<x-icon\b[^>]*>/', (string) file_get_contents($file->getPathname()), $tags);
            foreach ($tags[0] as $tag) {
                if (preg_match('/\bname="([a-z0-9-]+)"/', $tag, $n)) {
                    $set = preg_match('/\bset="regular"/', $tag) ? 'r' : 's';
                    if (! str_contains($sprite, 'id="'.$set.'-'.$n[1].'"')) {
                        $missing[] = $n[1].' ('.str_replace($root.'/', '', $file->getPathname()).')';
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)), 'Run php tools/build-assets.php and commit public/icons.svg');
    }
}
