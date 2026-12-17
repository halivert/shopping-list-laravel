<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from "vue"
import { router, usePage } from "@inertiajs/vue3"
import { useEcho } from "@laravel/echo-vue"

import type { Product } from "@/types/Product"
import type { User } from "@/types"
import type { Store } from "@/types/Store"
import AppButton from "@/components/ui/button/Button.vue"
import ProductChecklist from "@/components/products/ProductChecklist.vue"
import { checklistCount, quantityToBuy } from "@/composables/productHelpers"
import { useQueuedUpdates } from "@/composables/useQueuedUpdates"
import { formatCurrency, toLocalDateString } from "@/composables/formatHelpers"

const props = withDefaults(
    defineProps<{
        products: Product[]
        owner?: User
        deletedProductNames?: string[]
        stores?: Store[]
    }>(),
    {
        deletedProductNames: () => [],
        stores: () => [],
    }
)

const page = usePage()
const auth = computed(() => page.props.auth as { user: User })

// The owner of the list: explicitly passed on the shared page, self on home
const ownerId = computed(() => props.owner?.id ?? auth.value.user.id)

// Local reactive copy — updated by realtime events without a page reload
const items = ref<Product[]>([...props.products])

// Resync if Inertia reloads push fresh props (e.g. after adding a product)
watch(
    () => props.products,
    (next) => {
        items.value = [...next]
    }
)

// ── Summary ───────────────────────────────────────────────────────────────────

const requiredItems = computed(() => items.value.filter((p) => p.isRequired))

const articleCount = computed(() => requiredItems.value.length)

const totalUnits = computed(() => {
    const units = requiredItems.value.reduce(
        (sum, p) => sum + checklistCount(p),
        0
    )

    // Quantities can be fractional (kg, L): avoid 1.7300000000000002
    return Math.round(units * 100) / 100
})

const estimatedTotal = computed(() =>
    requiredItems.value.reduce((sum, p) => {
        if (!p.lastPrice) return sum
        return sum + p.lastPrice * quantityToBuy(p)
    }, 0)
)

// ── Optimistic updates ────────────────────────────────────────────────────────
// Local items change immediately so the checklist and summary header update
// before the server responds; changes are saved in one debounced request per
// product, so quick edits on several products are all kept.

const { queue: queueProductUpdate, flushAll: saveProductUpdates } =
    useQueuedUpdates<{
        is_required: boolean
        required_quantity: number
    }>((productId) => route("products.update", productId), {
        method: "put",
        delay: 600,
    })

function onChangeQuantity(productId: string, next: number) {
    const item = items.value.find((p) => p.id === productId)
    if (item) item.requiredQuantity = next

    queueProductUpdate(productId, { required_quantity: next })
}

function onChangeRequired(productId: string, required: boolean) {
    const item = items.value.find((p) => p.id === productId)
    if (item) item.isRequired = required

    queueProductUpdate(productId, { is_required: required })
}

// ── Store ─────────────────────────────────────────────────────────────────────
// The new day's items follow the chosen store's order. The choice is
// remembered per list in this browser only (a convenience, not shared).

const storeKey = computed(() => `shopping-day-store.${ownerId.value}`)

function readRememberedStore(): string | null {
    try {
        return localStorage.getItem(storeKey.value)
    } catch {
        return null
    }
}

const selectedStoreId = ref<string | null>(readRememberedStore())

// Fall back to the first store when the remembered one no longer exists
watch(
    () => props.stores,
    (stores) => {
        if (!stores.some((store) => store.id === selectedStoreId.value)) {
            selectedStoreId.value = stores.at(0)?.id ?? null
        }
    },
    { immediate: true }
)

function selectStore(storeId: string) {
    selectedStoreId.value = storeId

    try {
        localStorage.setItem(storeKey.value, storeId)
    } catch {
        // Storage unavailable (private mode…): just don't remember it
    }
}

// ── Start shopping day ────────────────────────────────────────────────────────

async function handleCreateShoppingDay(empty = false) {
    // The new day is built from the saved checklist, so wait for edits that
    // are still debouncing (e.g. a product checked right before tapping).
    await saveProductUpdates()

    router.post(
        route("users.shopping-days.store", { owner: ownerId.value }),
        {
            date: toLocalDateString(),
            empty,
            store_id: selectedStoreId.value,
        }
    )
}

// ── Realtime ──────────────────────────────────────────────────────────────────

const echoUpdated = useEcho<{ product: Product }>(
    `product-list.${ownerId.value}`,
    "Products\\Events\\ProductUpdated",
    ({ product }) => {
        const index = items.value.findIndex((p) => p.id === product.id)
        if (index >= 0) {
            items.value[index] = { ...items.value[index], ...product }
        }
    }
)

const echoCreated = useEcho<{ product: Product }>(
    `product-list.${ownerId.value}`,
    "Products\\Events\\ProductCreated",
    ({ product }) => {
        if (!items.value.some((p) => p.id === product.id)) {
            items.value.push(product)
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
    <div class="flex flex-col h-full">
        <!-- Summary header -->
        <header
            class="px-3 py-2 sticky top-0 bg-background z-10 border-b space-y-0.5"
        >
            <div class="flex flex-wrap justify-between items-center gap-x-3 gap-y-2">
                <div>
                    <span class="font-semibold">{{ articleCount }}</span>
                    {{ articleCount === 1 ? "artículo" : "artículos" }}
                    <span
                        v-if="totalUnits > 0 && totalUnits !== articleCount"
                        class="text-muted-foreground text-sm"
                    >
                        ({{ totalUnits }} unidades)
                    </span>
                </div>

                <div
                    class="flex gap-2 items-center w-full sm:w-auto [&>*]:flex-1 sm:[&>*]:flex-none"
                >
                    <AppButton
                        variant="secondary"
                        @click="handleCreateShoppingDay(true)"
                    >
                        Empezar de cero
                    </AppButton>

                    <AppButton
                        variant="default"
                        :disabled="articleCount === 0"
                        @click="handleCreateShoppingDay(false)"
                    >
                        Empezar día de compras
                    </AppButton>
                </div>
            </div>

            <div
                v-if="stores.length > 1"
                class="flex items-center gap-2 py-1 overflow-x-auto"
                role="radiogroup"
                aria-label="Tienda"
            >
                <span class="text-sm text-muted-foreground shrink-0">
                    Tienda:
                </span>
                <AppButton
                    v-for="store in stores"
                    :key="store.id"
                    type="button"
                    size="sm"
                    role="radio"
                    class="min-h-9 shrink-0"
                    :aria-checked="selectedStoreId === store.id"
                    :variant="
                        selectedStoreId === store.id ? 'default' : 'outline'
                    "
                    @click="selectStore(store.id)"
                >
                    {{ store.name }}
                </AppButton>
            </div>

            <div
                v-if="estimatedTotal > 0"
                class="text-sm text-muted-foreground"
            >
                Total estimado: {{ formatCurrency(estimatedTotal) }}
            </div>
        </header>

        <!-- Checklist -->
        <section class="px-3 flex-1 overflow-y-auto">
            <!-- Pass owner only for a shared page so add-product sends user_id -->
            <ProductChecklist
                :products="items"
                :user="owner"
                :deleted-product-names="deletedProductNames"
                @change-quantity="onChangeQuantity"
                @change-required="onChangeRequired"
            />
        </section>

        <!-- Footer -->
        <slot name="footer" />
    </div>
</template>
