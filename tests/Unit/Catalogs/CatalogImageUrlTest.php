<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogs;

use App\Rules\System\Catalogs\{CatalogImageList, CatalogImageUrl};
use PHPUnit\Framework\TestCase;

final class CatalogImageUrlTest extends TestCase {
    public function test_http_image_addresses_accept_cdn_queries_but_reject_other_protocols_and_credentials(): void {
        $rule = new CatalogImageUrl();
        foreach(['https://cdn.example.test/photo.webp', 'http://images.example.test/1.png', 'https://example.test/image?id=5&width=400', 'https://xn--xample-9ua.com/foto%C3%A1.png', 'https://example.test/a%20b.png'] as $url) {
            $this->assertTrue($rule->passes('image_urls.0', $url), $url);
        }
        foreach(['', null, [], 'photo.png', '//example.test/photo.png', 'ftp://example.test/photo.png', 'javascript:alert(1)', 'data:image/png;base64,AAAA', 'file:///image.png', 'https://user:pass@example.test/a.png', 'https://@example.test/a.png', 'https://example.test/a b.png', "https://example.test/\nimage.png", 'https://example.test/a\\b.png', 'https://example.test/'.str_repeat('a', 2048)] as $url) {
            $this->assertFalse($rule->passes('image_urls.0', $url));
        }
    }

    public function test_image_gallery_is_a_sequential_list(): void {
        $rule = new CatalogImageList();
        foreach([[], ['https://example.test/a.png'], ['a','b']] as $value) $this->assertTrue($rule->passes('image_urls', $value));
        foreach([null, 'url', ['url' => 'a'], [1 => 'a']] as $value) $this->assertFalse($rule->passes('image_urls', $value));
    }
}
