import { Product } from "./Product"
import { ShoppingDay } from "./ShoppingDay"

export interface ShoppingDayItem {
    id: string
    shoppingDay?: ShoppingDay
    product: Product
    index: number
    unitPrice: number
    quantity: number
    /** In the product's unit (0.022 kg); null when bought loose */
    packageSize: number | null
}
