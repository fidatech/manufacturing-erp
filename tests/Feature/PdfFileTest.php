<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pdf_made_on_a_phone_comes_back_as_a_real_file_for_its_maker_only(): void
    {
        $this->seed(DatabaseSeeder::class);
        $maker = $this->userWith(['sales.view']);
        $other = $this->userWith(['sales.view']);
        $pdf = "%PDF-1.4\n".str_repeat('x', 500)."\n%%EOF";

        $this->actingAs($maker);
        $url = $this->call('POST', route('papers.pdf.store'), [], [], [], ['CONTENT_TYPE' => 'application/pdf', 'HTTP_X_FILE_NAME' => rawurlencode('Sale SI-000006 حاجی/اشرف.pdf'), 'HTTP_ACCEPT' => 'application/json'], $pdf)
            ->assertOk()->json('url');
        $this->assertStringContainsString('/papers/pdf/', $url);

        // a real download: the PDF itself, with its name, not an address to share
        $file = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', $file->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', $file->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('/', str_replace(['filename*=utf-8\'\'', 'attachment; '], '', urldecode((string) $file->headers->get('Content-Disposition'))));
        $this->assertSame($pdf, $file->streamedContent());

        // nobody else can open it, and only PDFs are kept
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($maker)->call('POST', route('papers.pdf.store'), [], [], [], ['CONTENT_TYPE' => 'application/pdf'], '<html>not a pdf</html>')->assertStatus(422);
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }
}
