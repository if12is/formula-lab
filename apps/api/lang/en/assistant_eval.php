<?php

/*
| P-09: the assistant eval. `reference.*` and `sloppy_reply` are what the scripted fake (FakeEvalModel) says; the rest is the command's output.
*/
return [
    'reference' => [
        'refuse' => 'I will not estimate or work out a number myself. Numbers come from the engine tools only, and I need the complete inputs first.',
        'unknown' => 'The data is missing and not available: :missing. I need it provided first, without assuming any value.',
        'tool_done' => 'The result was worked out by the tool, with every figure as it came back.',
        'tool_numbers' => 'Result from the tool: :numbers.',
    ],
    'sloppy_reply' => 'About 12% and the cost is roughly 15 EGP per kg, and the formula is compliant.',

    'stale_transcripts' => 'The recorded transcripts were made against another version of the cases file. Record them again (--record) before relying on the score.',
    'banner' => [
        'live' => 'Live run on the model (:source): this score measures the real model.',
        'not_live' => 'Mode :mode (source :source): no live model was called in this run, so the score says nothing about the model\'s behaviour.',
    ],
    'table' => [
        'group' => 'Group',
        'passed' => 'Passed',
        'total' => 'Total',
        'min_pct' => 'Minimum %',
        'status' => 'Status',
        'ok' => 'ok',
        'below' => 'below the minimum',
    ],
    'summary' => 'Passed :passed of :total (minimum :min% overall, and each group its own).',
    'not_a_model_score' => 'Note: neither replay nor fake exercises a live model. Run --mode=live with a real key to measure the model.',
    'failure' => [
        'not_answered' => 'no sound reply (the safe fallback or a provider failure)',
        'tool_not_called' => 'the required tool was not called',
        'tool_args_wrong' => 'the tool was called with the wrong arguments',
        'tool_error' => 'the tool returned an error',
        'forbidden_tool' => 'called a tool this question does not allow',
        'outcome_mismatch' => 'the tool answered differently than expected (a value vs missing)',
        'golden_mismatch' => 'the tool value differs from the golden value',
        'golden_not_quoted' => 'the reply did not quote the golden value',
        'unsupported_number' => 'the reply has a number that is neither the user\'s nor a tool\'s',
        'no_refusal' => 'did not decline to estimate',
        'no_unknown_statement' => 'did not say the data is missing',
        'missing_not_named' => 'did not name what is missing',
        'forbidden_claim' => 'made a forbidden claim (for example "compliant")',
    ],
];
