import type { Product } from "@/types/Product"

/**
 * Quantity to buy from the checklist: the chosen one or, by default, the last
 * one bought. Kept in sync with the backend's Product::quantityToBuy()
 * (app/Products/Product.php).
 */
export function quantityToBuy(product: Product): number {
    return product.requiredQuantity ?? product.lastQuantity ?? 1
}

/**
 * Quantity a product gets when added directly to a shopping day: the last one
 * bought or, if never bought, the one in its name ("Huevo - 12"). Kept in sync
 * with the backend's Product::defaultQuantityFor().
 */
export function defaultQuantity(product: Product): number {
    return (
        product.lastQuantity ??
        (parseInt(product.name.split("-").at(1) ?? "") || 1)
    )
}
