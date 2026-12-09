<?php

namespace Tests\Feature\Security;

use App\Models\TradeMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** U-06 (A04): the endpoints that cost money or take files are rate limited: assistant, uploads, Sanad inbound. */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('uploads');
    }

    public function test_the_upload_routes_answer_429_after_the_limit_and_say_why(): void
    {
        config(['security.rate_limits.uploads_per_minute' => 2]);
        $material = TradeMaterial::factory()->create();
        $badUpload = fn () => $this->post(route('coa.store'), ['trade_material_id' => $material->id, 'file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')]);

        $badUpload()->assertSessionHasErrors('file');
        $badUpload()->assertSessionHasErrors('file');
        $third = $badUpload();

        $third->assertStatus(429);
        $this->assertSame(__('security.throttled'), $third->getContent());
        $this->assertNotNull($third->headers->get('Retry-After'));
    }

    public function test_the_upload_limit_answers_json_for_a_json_client(): void
    {
        config(['security.rate_limits.uploads_per_minute' => 1]);

        $this->postJson(route('coa.store'), [])->assertStatus(422);
        $this->postJson(route('coa.store'), [])->assertStatus(429)->assertJson(['message' => __('security.throttled')]);
    }

    public function test_the_pack_image_and_eda_document_routes_share_the_upload_limit(): void
    {
        config(['security.rate_limits.uploads_per_minute' => 1]);

        $this->postJson(route('coa.store'), [])->assertStatus(422);
        $this->postJson('/packaging/boms/'.fake()->uuid().'/image', [])->assertStatus(429);
        $this->postJson('/eda/'.fake()->uuid().'/items/some_item', [])->assertStatus(429);
    }

    public function test_the_assistant_routes_answer_429_after_the_limit(): void
    {
        config(['assistant.enabled' => true, 'assistant.rate_limit_per_minute' => 2]);
        RateLimiter::clear('assistant');

        $this->getJson('/api/assistant/consent')->assertOk();
        $this->getJson('/api/assistant/consent')->assertOk();
        $this->getJson('/api/assistant/consent')->assertStatus(429)->assertJson(['message' => __('assistant.throttled')]);
    }

    public function test_the_sanad_inbound_routes_answer_429_after_the_limit_even_without_a_token(): void
    {
        config(['sanad.inbound.requests_per_minute' => 2]);

        $this->getJson('/api/sanad/v1/outbox')->assertUnauthorized();
        $this->getJson('/api/sanad/v1/outbox')->assertUnauthorized();
        $this->getJson('/api/sanad/v1/outbox')->assertStatus(429)->assertJson(['message' => __('sanad.throttled')]);
    }

    public function test_the_desktop_sync_endpoints_answer_429_after_the_limit_before_any_licence_work(): void
    {
        RateLimiter::clear('sync');
        config(['security.rate_limits.sync_per_minute' => 2]);

        $this->postJson(route('api.sync.push'), [])->assertStatus(401);
        $this->getJson(route('api.sync.pull'))->assertStatus(401);
        $this->getJson(route('api.sync.pull'))->assertStatus(429)->assertJson(['message' => __('security.sync_throttled')]);
    }
}
