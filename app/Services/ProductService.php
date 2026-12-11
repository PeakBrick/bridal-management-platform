<?php

namespace App\Services;

use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use App\Models\Product;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use DomainException;

/**
 * Saves and removes products.
 */
class ProductService
{
    /**
     * @param  array{name: string, product_category_id: int|string, suggested_rent_amount: string|int|float|null, quantity: int|string, status: ProductStatus|string, current_location: ProductLocation|string}  $details
     */
    public function save(?Product $product, array $details): Product
    {
        $product ??= new Product;

        $product->fill([
            'name' => $details['name'],
            'product_category_id' => $details['product_category_id'],
            'suggested_rent_amount' => filled($details['suggested_rent_amount']) ? $details['suggested_rent_amount'] : null,
            'quantity' => (int) $details['quantity'],
            'status' => $details['status'],
            'current_location' => $details['current_location'],
        ])->save();

        return $product;
    }

    /**
     * A QR code of the product's ID as an inline SVG, so scanning it gives the ID the order search accepts.
     */
    public function qrCodeSvg(Product $product, int $size = 160): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, margin: 1), new SvgImageBackEnd)))
            ->writeString((string) $product->id);

        return substr($svg, (int) strpos($svg, '<svg'));
    }

    /**
     * Products that appear on orders are kept for the order history; archive or retire them instead.
     */
    public function canDelete(Product $product): bool
    {
        return ! $product->orderItems()->exists();
    }

    /**
     * @throws DomainException when the product is on an order.
     */
    public function delete(Product $product): void
    {
        if (! $this->canDelete($product)) {
            throw new DomainException('A product that is on an order cannot be deleted.');
        }

        $product->delete();
    }
}
