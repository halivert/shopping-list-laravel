<script setup lang="ts">
import { computed, onMounted, onUnmounted, watchEffect } from "vue"
import { useEcho } from "@laravel/echo-vue"

import type { ShoppingDayItem } from "@/types/ShoppingDayItem"
import { useQueuedUpdates } from "@/composables/useQueuedUpdates"
import ShoppingListItem from "./ShoppingListItem.vue"
import { ShoppingDay } from "@/types/ShoppingDay"

const model = defineModel<(ShoppingDayItem & { checked: boolean })[]>()
const total = defineModel<number>("total")
const calculatedTotal = defineModel<number>("calculatedTotal")
const estimatedTotal = defineModel<number>("estimatedTotal")

const props = withDefaults(
    defineProps<{
        shoppingDay: ShoppingDay
        hideChecked?: boolean
    }>(),
    { hideChecked: false }
)

const computedItems = computed(
    () =>
        (props.hideChecked
            ? model.value?.filter((item) => !item.checked)
            : model.value) ?? []
)

watchEffect(() => {
    let currentTotal = 0
    let prevTotal = 0
    let expectedTotal = 0

    for (const item of model.value ?? []) {
        if (Number.isNaN(item.unitPrice) || Number.isNaN(item.quantity)) {
            continue
        }

        const hasPrice = Boolean(item.unitPrice)

        currentTotal += item.unitPrice * item.quantity

        // Real price once filled in, the last one paid until then
        expectedTotal +=
            (item.unitPrice || item.product.lastPrice || 0) * item.quantity

        if (hasPrice) {
            prevTotal += (item.product.lastPrice ?? item.unitPrice) * item.quantity
        }
    }

    total.value = currentTotal
    calculatedTotal.value = prevTotal
    estimatedTotal.value = expectedTotal
})

// ── Saving item changes ───────────────────────────────────────────────────────
// Price and quantity set at once (e.g. from the unit price calculator) are
// merged into a single PATCH per item.

const { queue: queueItemUpdate } = useQueuedUpdates<{
    unitPrice: number
    quantity: number
    packageSize: number | null
    pricedAt: string
}>((itemId) =>
    route("shopping-days.items.update", {
        shoppingDay: props.shoppingDay.id,
        shoppingDayItem: itemId,
    })
)

// When an item is first priced, the time it was entered is sent along: it
// is the order of the route through the store (see LearnStoreOrder), and a
// save that fails for lack of signal is retried later. Corrections don't
// send it, so a retried first price keeps its original time.
const pricedItemIds = new Set(
    model.value?.filter((item) => item.unitPrice > 0).map(({ id }) => id)
)

function handleUpdateUnitPrice(itemId: string, unitPrice: number) {
    if (unitPrice > 0 && !pricedItemIds.has(itemId)) {
        pricedItemIds.add(itemId)
        queueItemUpdate(itemId, {
            unitPrice,
            pricedAt: new Date().toISOString(),
        })
        return
    }

    if (unitPrice <= 0) pricedItemIds.delete(itemId)

    queueItemUpdate(itemId, { unitPrice })
}

function handleUpdateQuantity(itemId: string, quantity: number) {
    queueItemUpdate(itemId, { quantity })
}

function handleUpdatePackageSize(itemId: string, packageSize: number | null) {
    queueItemUpdate(itemId, { packageSize })
}

const echoUpdated = useEcho<{ shoppingDayItem: ShoppingDayItem }>(
    `shopping-day-updated.${props.shoppingDay.id}`,
    "Shopping\\Events\\ShoppingDayItemUpdated",
    ({ shoppingDayItem }) => {
        const index =
            model.value?.findIndex(({ id }) => shoppingDayItem.id === id) ?? -1
        if (model.value && index >= 0) {
            if (model.value[index].unitPrice !== shoppingDayItem.unitPrice) {
                model.value[index].checked = Boolean(shoppingDayItem.unitPrice)
            }

            model.value[index].quantity = shoppingDayItem.quantity
            model.value[index].packageSize = shoppingDayItem.packageSize
            model.value[index].unitPrice = shoppingDayItem.unitPrice
        }
    }
)

const echoCreated = useEcho<{ shoppingDayItem: ShoppingDayItem }>(
    `shopping-day-updated.${props.shoppingDay.id}`,
    "Shopping\\Events\\ShoppingDayItemCreated",
    ({ shoppingDayItem }) => {
        const alreadyExists = model.value?.some(({ id }) => id === shoppingDayItem.id)
        if (!alreadyExists) {
            model.value?.push({
                ...shoppingDayItem,
                quantity: shoppingDayItem.quantity ?? 1,
                unitPrice: shoppingDayItem.unitPrice ?? 0,
                checked: Boolean(shoppingDayItem.unitPrice),
            })
        }
    }
)

onMounted(() => {
    echoUpdated.listen()
    echoCreated.listen()
})

onUnmounted(() => {
    echoUpdated.leave()
    echoCreated.leave()
})
</script>

<template>
    <div class="flex flex-col flex-1 relative">
        <ul
            role="list"
            class="max-w-full divide-y mt-2 p-1 flex-1 [&>li]:py-3"
        >
            <li v-for="item in computedItems" :key="item.id">
                <ShoppingListItem
                    v-model:unitPrice="item.unitPrice"
                    v-model:quantity="item.quantity"
                    v-model:packageSize="item.packageSize"
                    v-model:checked="item.checked"
                    :lastPrice="item.product.lastPrice"
                    :unit="item.product.unit"
                    @update:unitPrice="handleUpdateUnitPrice(item.id, $event)"
                    @update:quantity="handleUpdateQuantity(item.id, $event)"
                    @update:packageSize="
                        handleUpdatePackageSize(item.id, $event)
                    "
                >
                    {{ item.product.name }}
                </ShoppingListItem>
            </li>
        </ul>
    </div>
</template>
