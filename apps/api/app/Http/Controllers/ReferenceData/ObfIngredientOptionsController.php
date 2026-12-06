<?php

namespace App\Http\Controllers\ReferenceData;

use App\Http\Controllers\Controller;
use App\Services\ReferenceData\ObfListService;
use Illuminate\Http\JsonResponse;

/** E-09: JSON options for the ingredient filter of the Open Beauty Facts tab: [{ value, label }], most used first. */
class ObfIngredientOptionsController extends Controller
{
    public function __construct(private ObfListService $list) {}

    public function __invoke(): JsonResponse
    {
        return response()->json($this->list->ingredientOptions());
    }
}
