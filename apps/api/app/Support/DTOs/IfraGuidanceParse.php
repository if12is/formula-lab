<?php

namespace App\Support\DTOs;

/** What the parser read from the IFRA guidance text: the categories with the guidance's wording, and the product types placed in them. */
final readonly class IfraGuidanceParse
{
    /**
     * @param  list<array{code: string, group_code: string, position: int, description: string|null}>  $categories
     * @param  list<array{category_code: string, product_type: string, hash: string}>  $productTypes
     * @param  array<string, mixed>  $gaps
     */
    public function __construct(
        public array $categories,
        public array $productTypes,
        public array $gaps,
    ) {}
}
