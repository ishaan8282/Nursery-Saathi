<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

interface PublicNursery {
    name: string;
    slug: string;
    phone: string | null;
    address: string | null;
}

interface PublicItem {
    id: number;
    variety: { fruit_type: string; name: string };
    type: 'plant' | 'budwood';
    age_label: string | null;
    unit: 'plant' | 'stick';
    price: string;
    pieces_per_bundle: number | null;
    bundle_price: string | null;
    available_months: number[] | null;
}

interface PublicNurseryPageResponse {
    data: { nursery: PublicNursery; items: PublicItem[] };
    meta: { current_page: number; last_page: number; total: number };
}

const props = defineProps<{ slug: string }>();
const nursery = ref<PublicNursery | null>(null);
const items = ref<PublicItem[]>([]);
const currentPage = ref(1);
const lastPage = ref(1);
const totalItems = ref(0);
const loading = ref(true);
const errorMessage = ref('');

const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const firstItem = computed(() => totalItems.value === 0 ? 0 : (currentPage.value - 1) * 12 + 1);
const lastItem = computed(() => Math.min(currentPage.value * 12, totalItems.value));

function formatInr(amount: string): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}

async function loadPage(page = 1): Promise<void> {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await fetch(`/api/public/nurseries/${encodeURIComponent(props.slug)}?page=${page}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const result = await response.json().catch(() => null) as PublicNurseryPageResponse | null;

        if (!response.ok || !result) {
            throw new Error(response.status === 404
                ? 'Nursery page nahi mili ya abhi available nahi hai.'
                : 'Page load nahi hui. Dobara try karein.');
        }

        nursery.value = result.data.nursery;
        items.value = result.data.items;
        currentPage.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
        totalItems.value = result.meta.total;
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Page load nahi hui. Dobara try karein.';
    } finally {
        loading.value = false;
    }
}

onMounted(() => loadPage());
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-5xl flex-col px-4 pb-10 pt-5 sm:px-6 lg:px-8">
        <header class="flex items-center gap-3 border-b border-stone-200 pb-4">
            <a href="/" class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-label="Nursery Saathi home">✿</a>
            <div>
                <p class="text-sm font-semibold text-emerald-900">Nursery Saathi</p>
                <p class="text-xs text-stone-600">Fruit plants and budwood</p>
            </div>
        </header>

        <section class="grid flex-1 content-start gap-5 py-7">
            <div v-if="nursery" class="grid gap-2 rounded-3xl bg-emerald-900 p-5 text-white sm:p-7">
                <p class="text-sm font-semibold text-emerald-100">Welcome to</p>
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ nursery.name }}</h1>
                <p v-if="nursery.address" class="text-sm leading-6 text-emerald-50">{{ nursery.address }}</p>
                <a v-if="nursery.phone" :href="`tel:${nursery.phone}`" class="mt-2 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-white px-5 font-bold text-emerald-950 sm:w-fit">Call nursery · {{ nursery.phone }}</a>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="text-xl font-bold">Available plants & budwood</h2>
                    <p class="mt-1 text-sm text-stone-600">Current rates · Call to book</p>
                </div>
                <p v-if="!loading && !errorMessage" class="text-sm text-stone-600">{{ totalItems }} available options</p>
            </div>

            <div v-if="loading" class="rounded-2xl border border-stone-200 bg-white px-5 py-10 text-center text-stone-600" role="status">List load ho rahi hai…</div>
            <div v-else-if="errorMessage" class="grid gap-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-8 text-center" role="alert">
                <p class="text-sm leading-6 text-red-900">{{ errorMessage }}</p>
                <button type="button" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="loadPage(currentPage)">Try again</button>
            </div>
            <div v-else-if="items.length === 0" class="rounded-2xl border border-stone-200 bg-white px-5 py-10 text-center">
                <p class="font-bold">Abhi items available nahi hain</p>
                <p class="mt-2 text-sm leading-6 text-stone-600">Nursery se phone par poochhein.</p>
                <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="mt-4 inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white">Call nursery</a>
            </div>
            <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="item in items" :key="item.id" class="grid content-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                    <div>
                        <p class="font-bold">{{ item.variety.name }}</p>
                        <p class="mt-1 text-sm capitalize text-stone-600">{{ item.variety.fruit_type }} · {{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p>
                    </div>
                    <div class="rounded-xl bg-emerald-50 p-3">
                        <p class="text-xs font-semibold text-emerald-900">Price per {{ item.unit }}</p>
                        <p class="mt-1 text-xl font-bold text-emerald-950">₹{{ formatInr(item.price) }}</p>
                    </div>
                    <div v-if="item.bundle_price" class="rounded-xl bg-amber-50 p-3">
                        <p class="text-xs font-semibold text-amber-900">{{ item.pieces_per_bundle }} sticks ka bundle</p>
                        <p class="mt-1 font-bold text-amber-950">₹{{ formatInr(item.bundle_price) }}</p>
                    </div>
                    <p v-if="item.available_months?.length" class="text-xs text-stone-600">Available months: {{ item.available_months.map((month) => monthNames[month - 1]).join(', ') }}</p>
                    <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="mt-1 inline-flex min-h-11 items-center justify-center rounded-xl border border-emerald-800 px-4 text-sm font-bold text-emerald-900">Call to book</a>
                </li>
            </ul>

            <nav v-if="!loading && !errorMessage && lastPage > 1" class="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between" aria-label="Available item pages">
                <p class="text-center text-sm text-stone-600 sm:text-left">Showing {{ firstItem }}–{{ lastItem }} of {{ totalItems }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" :disabled="currentPage === 1" class="min-h-12 rounded-xl border border-stone-300 px-4 font-bold disabled:opacity-50" @click="loadPage(currentPage - 1)">Previous</button>
                    <button type="button" :disabled="currentPage === lastPage" class="min-h-12 rounded-xl border border-stone-300 px-4 font-bold disabled:opacity-50" @click="loadPage(currentPage + 1)">Next</button>
                </div>
            </nav>
        </section>
    </main>
</template>
