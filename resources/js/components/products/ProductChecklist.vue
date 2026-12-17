<script setup lang="ts">
import { useForm } from "@inertiajs/vue3"

import type { Product } from "@/types/Product"
import type { User } from "@/types"
import {
    checklistCount,
    formatPackageSize,
} from "@/composables/productHelpers"
import AppInput from "@/components/ui/input/Input.vue"
import AppButton from "@/components/ui/button/Button.vue"
import AppCheckbox from "@/components/ui/checkbox/Checkbox.vue"
import SuggestionsDatalist from "@/components/products/SuggestionsDatalist.vue"

const props = withDefaults(
    defineProps<{
        products: Product[]
        user?: User
        deletedProductNames?: string[]
    }>(),
    {
        deletedProductNames: () => [],
    }
)

const emit = defineEmits<{
    changeQuantity: [productId: string, next: number]
    changeRequired: [productId: string, required: boolean]
}>()

// ── Add new product ───────────────────────────────────────────────────────────

const productForm = useForm({
    name: "",
    products: [] as string[],
})

function handleMarkdownProducts() {
    productForm.products = productForm.name
        .split(/- \[[\s|x]\]/)
        .map((item) => item.trim())
        .filter(Boolean)
}

function handleNewProduct() {
    productForm
        .transform((data) => ({
            name: data.products.length === 1 ? data.name : undefined,
            products: data.products.length > 1 ? data.products : undefined,
            user_id: props.user ? props.user.id : undefined,
        }))
        .post(route("products.store"), {
            onSuccess: () => productForm.reset(),
            preserveScroll: true,
        })
}

// ── Checklist state ───────────────────────────────────────────────────────────

function handleRequiredChange(product: Product, checked: boolean) {
    emit("changeRequired", product.id, checked)
}

function decrementQuantity(product: Product) {
    // Back to whole units when the last purchase was e.g. 1.35 kg
    const next = Math.ceil(checklistCount(product) - 1)
    if (next < 1) return
    if ("vibrate" in navigator) navigator.vibrate(50)
    emit("changeQuantity", product.id, next)
}

function incrementQuantity(product: Product) {
    if ("vibrate" in navigator) navigator.vibrate(50)
    emit("changeQuantity", product.id, Math.floor(checklistCount(product) + 1))
}
</script>

<template>
    <section class="py-3">
        <ul class="space-y-1">
            <li
                v-for="product in products"
                :key="product.id"
                class="flex items-center gap-3 min-h-11"
            >
                <!-- Required checkbox -->
                <AppCheckbox
                    :id="`req-${product.id}`"
                    :checked="product.isRequired"
                    class="accent-primary size-5 shrink-0 cursor-pointer"
                    @update:checked="
                        (value) => handleRequiredChange(product, value)
                    "
                ></AppCheckbox>

                <!-- Product name — tapping toggles the checkbox via <label for> -->
                <label
                    :for="`req-${product.id}`"
                    class="flex-1 min-w-0 py-2 break-words cursor-pointer select-none"
                    :class="{ 'font-medium': product.isRequired }"
                >
                    {{ product.name }}
                </label>

                <!-- Quantity stepper (only when required) -->
                <div
                    v-if="product.isRequired"
                    class="flex items-center gap-1 shrink-0"
                >
                    <button
                        type="button"
                        class="size-9 rounded bg-secondary disabled:opacity-30 disabled:cursor-not-allowed p-1.5"
                        :disabled="checklistCount(product) <= 1"
                        @click="decrementQuantity(product)"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.5"
                            stroke="currentColor"
                            class="mx-auto"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M18 12H6"
                            />
                        </svg>
                    </button>

                    <span class="min-w-6 text-center text-sm tabular-nums">
                        {{ checklistCount(product) }}<span
                            v-if="product.unit && product.lastPackageSize"
                            class="block text-xs text-muted-foreground whitespace-nowrap"
                            >×
                            {{
                                formatPackageSize(
                                    product.lastPackageSize,
                                    product.unit
                                )
                            }}</span
                        ><span
                            v-else-if="product.unit"
                            class="text-xs text-muted-foreground"
                            >{{ " " + product.unit }}</span
                        >
                    </span>

                    <button
                        type="button"
                        class="size-9 rounded bg-primary text-background p-1.5"
                        @click="incrementQuantity(product)"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.5"
                            stroke="currentColor"
                            class="mx-auto"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 6v12m6-6H6"
                            />
                        </svg>
                    </button>
                </div>
            </li>

            <!-- Add new product form -->
            <li class="list-none pt-1">
                <form
                    class="inline-flex w-full h-10 gap-2"
                    @submit.prevent="handleNewProduct"
                >
                    <AppInput
                        class="rounded-e-none h-[unset]"
                        v-model="productForm.name"
                        list="deleted-products-home"
                        autocomplete="off"
                        @change="handleMarkdownProducts"
                        required
                    />

                    <SuggestionsDatalist
                        id="deleted-products-home"
                        :names="deletedProductNames"
                    />

                    <AppButton
                        class="rounded-s-none aspect-square h-[unset] w-auto p-0"
                        :disabled="productForm.processing"
                    >
                        <div
                            v-if="productForm.processing"
                            class="border-2 border-transparent border-b-current border-l-current size-5 block aspect-square rounded-3xl animate-spin"
                        />

                        <svg
                            v-else
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            class="size-5"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm13.36-1.814a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </AppButton>
                </form>
            </li>
        </ul>
    </section>
</template>
