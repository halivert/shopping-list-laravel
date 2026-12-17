import type { Product } from "@/types/Product"

/** Match the database precision: decimal(9, 4) for prices and quantities. */
export function round4(n: number): number {
    return Math.round(n * 10_000) / 10_000
}

// ── Packages ──────────────────────────────────────────────────────────────────
// Quantities and prices are always saved per unit (kg, L), so that packages of
// different sizes can be compared. Products bought in packages also save the
// package size (0.022 kg) and are shown and edited as packages: 5 × 22 g.

/** Number of packages in a quantity: 0.11 kg in pouches of 0.022 kg → 5 */
export function packageCount(quantity: number, packageSize: number): number {
    return Math.round((quantity / packageSize) * 100) / 100
}

/** "22 g", "1.5 L": sizes under 1 kg or 1 L use the small unit, as labels do */
export function formatPackageSize(size: number, unit: string): string {
    if (size >= 1) return `${size} ${unit}`

    return `${round4(size * 1000)} ${unit === "L" ? "ml" : "g"}`
}

// ── Default quantities ────────────────────────────────────────────────────────

/**
 * Number shown and edited in the checklist: packages for products bought in
 * packages, units otherwise. The last one bought unless another was chosen.
 */
export function checklistCount(product: Product): number {
    if (product.requiredQuantity !== null) return product.requiredQuantity
    if (!product.lastQuantity) return 1

    return product.lastPackageSize
        ? packageCount(product.lastQuantity, product.lastPackageSize)
        : product.lastQuantity
}

/**
 * Quantity to buy from the checklist, in the product's unit. Kept in sync with
 * the backend's Product::quantityToBuy() (app/Products/Product.php).
 */
export function quantityToBuy(product: Product): number {
    return product.requiredQuantity !== null
        ? product.requiredQuantity * (product.lastPackageSize ?? 1)
        : (product.lastQuantity ?? 1)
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
