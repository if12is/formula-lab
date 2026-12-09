<?php

namespace Tests\Feature\Calculators;

use App\Services\Calculator\SoapPropertyMapService;
use Tests\TestCase;

/**
 * F-07: the soap property maps the saponification calculator offers. Both are community conventions (L6) compared by an AI agent with the text
 * of an opened source (self_reviewed, never a chemist's signature); the iodine value map carries the per-acid factors with their decimals.
 */
class SoapPropertyMapServiceTest extends TestCase
{
    public function test_both_maps_are_offered_self_reviewed_with_community_confidence_and_their_source_page(): void
    {
        $options = collect(app(SoapPropertyMapService::class)->options())->keyBy('value');

        $this->assertSame(['iodine-value', 'soapcalc'], $options->keys()->all());

        foreach ($options as $option) {
            $this->assertSame('L6_community', $option['confidence']);
            $this->assertSame('self_reviewed', $option['reviewStatus']);
            $this->assertFalse($option['pendingVerification']);
            $this->assertStringStartsWith('https://soapformulator.com/learn/', $option['reviewSourceUrl']);
        }
    }

    public function test_the_iodine_map_hands_the_engine_its_factors_as_decimal_strings_and_leaves_ins_out(): void
    {
        $iodine = collect(app(SoapPropertyMapService::class)->options())->firstWhere('value', 'iodine-value');

        $this->assertSame(['oleic', 'linoleic', 'linolenic', 'palmitoleic', 'ricinoleic'], $iodine['acids']);
        $this->assertSame(['ins'], $iodine['notMapped']);
        $this->assertSame(
            ['0.860', '1.732', '2.616', '0.950', '0.816'],
            array_column($iodine['map']['properties']['iodine']['terms'], 'coef'),
        );
        // Exactly the shape of the engine's PropertyMap: nothing else crosses over.
        $this->assertSame(['sourceId', 'confidence', 'properties'], array_keys($iodine['map']));
    }
}
