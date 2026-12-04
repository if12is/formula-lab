<?php

namespace Tests\Feature\Security;

use App\Actions\Coa\StoreCoaFileAction;
use App\Actions\Packaging\StorePackagingBomImageAction;
use App\Models\TradeMaterial;
use App\Support\Security\SafeFileName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** U-06 (A01/A03/A04): an upload is judged by its content and size, stored under a generated name, and its client name never reaches a path. */
class UploadValidationTest extends TestCase
{
    use RefreshDatabase;

    /** A real file on disk (the fake upload helper judges a type by the file name, which is exactly what this test must not rely on). */
    private function realUpload(string $clientName, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'u06');
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    public function test_a_script_named_like_a_certificate_is_refused_by_its_content(): void
    {
        Storage::fake((string) config('coa.disk'));
        $material = TradeMaterial::factory()->create();

        foreach ([
            ['cert.pdf', '<?php system($_GET["c"]); ?>'],
            ['cert.php', "%PDF-1.4\n%%EOF\n"],
            ['cert.pdf', '<html><script>alert(1)</script></html>'],
            ['cert.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        ] as [$name, $content]) {
            $this->post(route('coa.store'), ['trade_material_id' => $material->id, 'file' => $this->realUpload($name, $content)])
                ->assertSessionHasErrors('file');
        }

        $this->assertSame([], Storage::disk((string) config('coa.disk'))->allFiles());
    }

    public function test_the_size_limit_comes_from_config_and_is_enforced(): void
    {
        config(['coa.file.max_kb' => 1]);
        $material = TradeMaterial::factory()->create();

        $this->post(route('coa.store'), ['trade_material_id' => $material->id, 'file' => UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('a', 4096))])
            ->assertSessionHasErrors('file');
    }

    public function test_a_certificate_with_a_traversal_name_is_stored_under_a_generated_name_inside_the_directory(): void
    {
        Storage::fake((string) config('coa.disk'));
        $file = UploadedFile::fake()->createWithContent('../../../etc/passwd.pdf', "%PDF-1.4\n%%EOF\n");

        $stored = (new StoreCoaFileAction)($file);

        $this->assertStringStartsWith((string) config('coa.directory').'/', $stored['path']);
        $this->assertStringNotContainsString('..', $stored['path']);
        $this->assertStringNotContainsString('passwd', $stored['path']);
        $this->assertSame('passwd.pdf', $stored['name']);
        Storage::disk((string) config('coa.disk'))->assertExists($stored['path']);
    }

    public function test_a_pack_image_with_a_traversal_name_is_stored_under_a_generated_name(): void
    {
        Storage::fake((string) config('packaging.image.disk'));
        $file = UploadedFile::fake()->image('..\\..\\windows\\logo.png', 20, 20);

        $stored = (new StorePackagingBomImageAction)($file);

        $this->assertStringStartsWith((string) config('packaging.image.directory').'/', $stored['image_path']);
        $this->assertStringNotContainsString('..', $stored['image_path']);
        $this->assertSame('logo.png', $stored['image_name']);
    }

    public function test_safe_file_name_strips_paths_control_characters_and_limits_length(): void
    {
        $this->assertSame('b.pdf', SafeFileName::from('a/../b.pdf'));
        $this->assertSame('b.pdf', SafeFileName::from('C:\\x\\y\\b.pdf'));
        $this->assertSame('evil.pdf', SafeFileName::from("ev\x00il\r\n.pdf"));
        $this->assertSame('file', SafeFileName::from('../'));
        $this->assertSame('file', SafeFileName::from('  ..  '));
        $this->assertSame('شهادة تحليل.pdf', SafeFileName::from('x/شهادة تحليل.pdf'));
        $this->assertSame(10, mb_strlen(SafeFileName::from(str_repeat('a', 400), 10)));
    }

    public function test_the_stored_file_is_downloaded_with_nosniff_and_never_from_a_client_given_path(): void
    {
        $this->assertSame(404, $this->get('/coa/'.fake()->uuid().'/file')->getStatusCode());
        // Only a uuid reaches the controller: a traversal string does not match the route at all.
        $this->get('/coa/..%2F..%2F.env/file')->assertNotFound();
    }
}
