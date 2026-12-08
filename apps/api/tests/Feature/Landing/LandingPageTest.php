<?php

namespace Tests\Feature\Landing;

use App\Services\License\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/** W-05: the public landing page (/welcome): open past the gates, fed from config, honest about what exists, never names the alternative. */
class LandingPageTest extends TestCase
{
    use IssuesTestLicenses;
    use RefreshDatabase;

    /** The names the other side goes by: none of them may reach a visitor. */
    private const COMPETITOR_PATTERN = '/formula[\s_-]*studio|formulastudio|pages\.dev|workers\.dev|ismail/i';

    public function test_it_renders_the_landing_page_without_touching_the_root(): void
    {
        $this->get(route('landing.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Landing/Show')
            ->has('plans', 3)
            ->has('features')
            ->has('comparison')
            ->where('urls.app', '/')
            ->where('urls.terms', '/terms'));

        $this->assertSame('/welcome', route('landing.show', [], false));
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }

    public function test_it_is_open_past_the_terms_gate_and_the_plan_gate(): void
    {
        config(['terms.enforce' => true]);
        $this->installLicense(null);

        $this->get(route('landing.show'))->assertOk();
        $this->get(route('home'))->assertRedirect(route('terms.show'));
        $this->assertTrue(app(PlanCatalog::class)->isAlwaysOpen('landing.show'));
    }

    public function test_the_prices_and_savings_are_read_from_the_plan_config_as_exact_decimal_strings(): void
    {
        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
            ->where('plans.0.key', 'free')
            ->where('plans.0.free', true)
            ->where('plans.0.trial_days', null)
            ->where('plans.1.key', 'professional')
            ->where('plans.1.monthly', '199')
            ->where('plans.1.annual', '1990')
            ->where('plans.1.saving.saving', '398')
            ->where('plans.1.saving.saving_percent', '16.667')
            ->where('plans.1.trial_days', 14)
            ->where('plans.1.highlighted', true)
            ->where('plans.2.key', 'factory')
            ->where('plans.2.monthly', '399')
            ->where('plans.2.annual', '3990')
            ->where('plans.2.saving.saving', '798')
            ->where('pricing.currency', 'EGP')
            ->where('pricing.first_year_lock', true));
    }

    public function test_changing_the_plan_config_changes_the_page(): void
    {
        config(['plans.plans.professional.prices.monthly' => '250', 'plans.plans.professional.prices.annual' => '2000']);

        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
            ->where('plans.1.monthly', '250')
            ->where('plans.1.saving.saving', '1000')
            ->where('comparison.0.price.ours', '250')
            ->where('comparison.0.price.below.difference', '-1'));
    }

    public function test_a_feature_with_no_screens_yet_is_flagged_coming_soon_in_every_plan(): void
    {
        $this->get(route('landing.show'))->assertInertia(function (Assert $page) {
            $factory = Arr::first($page->toArray()['props']['plans'], fn (array $plan): bool => $plan['key'] === 'factory');
            $multi = Arr::first($factory['features'], fn (array $feature): bool => $feature['key'] === 'multi_user');
            $formulas = Arr::first($factory['features'], fn (array $feature): bool => $feature['key'] === 'formulas');
            $this->assertTrue($multi['coming_soon']);
            $this->assertTrue($multi['included']);
            $this->assertFalse($formulas['coming_soon']);

            $free = Arr::first($page->toArray()['props']['plans'], fn (array $plan): bool => $plan['key'] === 'free');
            $this->assertFalse(Arr::first($free['features'], fn (array $feature): bool => $feature['key'] === 'formulas')['included']);
        });
    }

    public function test_the_unbuilt_offline_apps_are_marked_coming_soon_and_everything_else_is_available(): void
    {
        $this->get(route('landing.show'))->assertInertia(function (Assert $page) {
            $statuses = collect($page->toArray()['props']['features'])->pluck('status', 'key')->all();
            $this->assertSame('coming_soon', $statuses['offline']);
            unset($statuses['offline']);
            $this->assertSame(['available'], array_values(array_unique($statuses)));
        });

        // The desktop app exists as a first slice (S-09) but is not installable yet: no packaging config, so "coming soon" stays honest.
        $this->assertFileDoesNotExist(base_path('../desktop/electron-builder.yml'));
        $this->assertFileDoesNotExist(base_path('../desktop/forge.config.js'));
        // The Android shell exists as source (S-10) but no APK is built, so "coming soon" stays honest.
        $this->assertEmpty(glob(base_path('../mobile/android/app/build/outputs/apk/*/*.apk')) ?: []);
    }

    public function test_the_price_rows_carry_the_computed_gap_to_the_researched_figures(): void
    {
        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
            ->where('comparison.0.key', 'price_monthly')
            ->where('comparison.0.price.ours', '199')
            ->where('comparison.0.price.theirs', '249')
            ->where('comparison.0.price.below.difference', '50')
            ->where('comparison.0.price.below.percent', '20.08')
            ->where('comparison.1.key', 'price_annual')
            ->where('comparison.1.price.ours', '1990')
            ->where('comparison.1.price.theirs', '2249')
            ->where('comparison.1.price.below.difference', '259')
            ->where('comparison.1.price.below.percent', '11.516')
            ->where('comparison.2.params.days', 14)
            ->where('research.date', '2026-12-04'));
    }

    public function test_the_call_to_action_is_null_until_the_owner_sets_a_channel(): void
    {
        config(['landing.contact.whatsapp' => null, 'landing.contact.email' => null]);
        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page->where('contact', null));
    }

    public function test_a_whatsapp_number_becomes_a_wa_me_link_with_a_prefilled_message(): void
    {
        config(['landing.contact.whatsapp' => '201000000000', 'landing.contact.email' => 'ignored@example.test']);

        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
            ->where('contact.channel', 'whatsapp')
            ->where('contact.url', fn (string $url): bool => str_starts_with($url, 'https://wa.me/201000000000?text=') && ! str_contains($url, ' ')));
    }

    public function test_an_email_becomes_a_mailto_link_and_a_bad_whatsapp_value_is_ignored_not_repaired(): void
    {
        config(['landing.contact.whatsapp' => '+20 100 000', 'landing.contact.email' => 'hello@example.test']);

        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
            ->where('contact.channel', 'email')
            ->where('contact.url', fn (string $url): bool => str_starts_with($url, 'mailto:hello@example.test?subject=')));
    }

    public function test_a_malformed_email_with_no_whatsapp_gives_no_channel(): void
    {
        config(['landing.contact.whatsapp' => null, 'landing.contact.email' => 'not-an-address']);
        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page->where('contact', null));
    }

    public function test_the_security_headers_are_the_same_as_the_rest_of_the_app(): void
    {
        $landing = $this->get(route('landing.show'));
        $home = $this->get(route('home'));

        $strip = fn (string $csp): string => preg_replace("/'nonce-[^']+'/", "'nonce-X'", $csp);
        $this->assertStringContainsString("'nonce-", (string) $landing->headers->get('Content-Security-Policy'));
        $this->assertSame($strip((string) $home->headers->get('Content-Security-Policy')), $strip((string) $landing->headers->get('Content-Security-Policy')));
        foreach (['X-Content-Type-Options', 'Referrer-Policy', 'X-Frame-Options', 'Permissions-Policy'] as $header) {
            $this->assertSame($home->headers->get($header), $landing->headers->get($header), $header);
        }
        $this->assertStringNotContainsString('https://wa.me', (string) $landing->headers->get('Content-Security-Policy'));
    }

    public function test_the_alternative_is_never_named_in_the_page_text_props_or_html(): void
    {
        $response = $this->get(route('landing.show'))->assertOk();
        $this->assertDoesNotMatchRegularExpression(self::COMPETITOR_PATTERN, $response->getContent());

        $this->get(route('landing.show'))->assertInertia(fn (Assert $page) => $this->assertDoesNotMatchRegularExpression(self::COMPETITOR_PATTERN, json_encode($page->toArray()['props'], JSON_UNESCAPED_UNICODE)));

        foreach (['ar', 'en'] as $locale) {
            $this->assertDoesNotMatchRegularExpression(self::COMPETITOR_PATTERN, (string) file_get_contents(lang_path("{$locale}/landing.php")), $locale);
        }
        $this->assertDoesNotMatchRegularExpression(self::COMPETITOR_PATTERN, (string) file_get_contents(config_path('landing.php')));
    }

    public function test_no_price_or_figure_is_written_in_the_lang_files(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $text = (string) file_get_contents(lang_path("{$locale}/landing.php"));
            foreach (['199', '399', '1990', '3990', '249', '2249', '2988', '2990'] as $figure) {
                $this->assertStringNotContainsString($figure, $text, "{$locale}: price {$figure} typed in lang");
            }
        }
    }

    public function test_no_testimonial_customer_count_or_certification_is_claimed(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $text = mb_strtolower(implode("\n", Arr::dot(require lang_path("{$locale}/landing.php"))));
            foreach (['testimonial', 'iso 9001', 'iso9001', 'customers trust', 'trusted by', 'عملاءنا', 'ثقة عملاء', 'شهادة أيزو', 'مصنع بيستخدم', 'factories use'] as $claim) {
                $this->assertStringNotContainsString($claim, $text, "{$locale}: {$claim}");
            }
        }
    }

    public function test_every_feature_claim_points_at_files_that_exist_in_the_repository(): void
    {
        foreach ((array) config('landing.features') as $feature) {
            $this->assertNotSame([], $feature['evidence'], $feature['key']);
            foreach ($feature['evidence'] as $path) {
                $this->assertFileExists($this->repositoryPath($path), "feature {$feature['key']}: {$path}");
            }
        }
    }

    public function test_every_comparison_row_is_backed_by_the_research_file_and_by_repository_paths(): void
    {
        $research = (string) file_get_contents($this->repositoryPath((string) config('landing.research.file')));
        $this->assertStringContainsString('Read on '.config('landing.research.date'), $research, 'the footnote date is the date the research was read');

        foreach ((array) config('landing.comparison') as $row) {
            $this->assertStringContainsString($row['evidence'], $research, "row {$row['key']}: quote not in the research file");
            foreach ($row['ours_evidence'] as $path) {
                $this->assertFileExists($this->repositoryPath($path), "row {$row['key']}: {$path}");
            }
            if (($row['ours_state'] ?? null) === 'yes' && $row['key'] !== 'ads') {
                $this->assertNotSame([], $row['ours_evidence'], "row {$row['key']}: a claim of ours needs a repository path");
            }
        }
    }

    public function test_a_not_listed_statement_never_says_they_lack_the_thing(): void
    {
        foreach ((array) config('landing.comparison') as $row) {
            if (($row['theirs_state'] ?? null) !== 'not_listed') {
                continue;
            }
            foreach (['ar', 'en'] as $locale) {
                $text = (string) trans("landing.compare.rows.{$row['key']}.theirs", [], $locale);
                $this->assertMatchesRegularExpression($locale === 'ar' ? '/مش مذكور/u' : '/Not listed/', $text, "{$locale} {$row['key']}");
            }
        }
    }

    public function test_every_card_and_row_has_its_text_in_both_locales(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $has = fn (string $key): bool => trans("landing.{$key}", [], $locale) !== "landing.{$key}";
            foreach ((array) config('landing.features') as $feature) {
                $this->assertTrue($has("features.items.{$feature['key']}.title") && $has("features.items.{$feature['key']}.body"), "{$locale} feature {$feature['key']}");
            }
            foreach ((array) config('landing.comparison') as $row) {
                $this->assertTrue($has("compare.rows.{$row['key']}.label"), "{$locale} row {$row['key']}");
                $keys = ($row['kind'] ?? 'text') === 'price' ? ['note'] : ['ours', 'theirs'];
                foreach ($keys as $key) {
                    $this->assertTrue($has("compare.rows.{$row['key']}.{$key}"), "{$locale} row {$row['key']} {$key}");
                }
            }
        }
    }

    public function test_the_landing_lang_group_is_shared_with_the_frontend_in_both_locales(): void
    {
        $this->assertContains('landing', config('ui.shared_groups'));

        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction) {
            $this->withCookie(config('ui.cookies.locale'), $locale)->get(route('landing.show'))->assertInertia(fn (Assert $page) => $page
                ->where('locale.current', $locale)
                ->where('locale.direction', $direction)
                ->where('translations', fn ($translations): bool => isset($translations['landing.hero.title']) && isset($translations['landing.compare.footnote'])));
        }
    }

    private function repositoryPath(string $path): string
    {
        return base_path('../../'.$path);
    }
}
