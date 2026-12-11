<?php

namespace App\Services;

use App\Models\ProductCategory;
use DomainException;

/**
 * Saves and removes product categories.
 */
class ProductCategoryService
{
    public function save(?ProductCategory $category, string $name, ?int $measurementTemplateId): ProductCategory
    {
        $category ??= new ProductCategory;

        $category->fill([
            'name' => trim($name),
            'measurement_template_id' => $measurementTemplateId,
        ])->save();

        return $category;
    }

    /**
     * A category can only be deleted once it has no products.
     */
    public function canDelete(ProductCategory $category): bool
    {
        return ! $category->products()->exists();
    }

    /**
     * @throws DomainException when the category still has products.
     */
    public function delete(ProductCategory $category): void
    {
        if (! $this->canDelete($category)) {
            throw new DomainException('A category that still has products cannot be deleted.');
        }

        $category->delete();
    }
}
