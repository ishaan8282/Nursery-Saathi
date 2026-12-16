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
    image_url: string | null;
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
    data: {
        nursery: PublicNursery;
        items: PublicItem[];
        filters: { type_counts: { plant: number; budwood: number }; fruit_types: string[] };
    };
    meta: { current_page: number; last_page: number; total: number };
}

const props = defineProps<{ slug: string }>();
const nursery = ref<PublicNursery | null>(null);
const items = ref<PublicItem[]>([]);
const currentPage = ref(1);
const lastPage = ref(1);
const totalItems = ref(0);
const typeCounts = ref({ plant: 0, budwood: 0 });
const fruitTypes = ref<string[]>([]);
const selectedType = ref<'plant' | 'budwood'>('plant');
const selectedFruit = ref('all');
const searchText = ref('');
const loading = ref(true);
const errorMessage = ref('');
const brokenImageIds = ref<Set<number>>(new Set());
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let latestRequest = 0;

const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const firstItem = computed(() => totalItems.value === 0 ? 0 : (currentPage.value - 1) * 12 + 1);
const lastItem = computed(() => Math.min(currentPage.value * 12, totalItems.value));
const activeTypeCount = computed(() => typeCounts.value[selectedType.value]);

function formatInr(amount: string): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}

function hasWorkingImage(item: PublicItem): boolean {
    return item.image_url !== null && !brokenImageIds.value.has(item.id);
}

function markImageBroken(item: PublicItem): void {
    brokenImageIds.value = new Set([...brokenImageIds.value, item.id]);
}

async function loadPage(page = 1): Promise<void> {
    const requestId = ++latestRequest;
    loading.value = true;
    errorMessage.value = '';

    try {
        const query = new URLSearchParams({
            page: String(page),
            per_page: '12',
            type: selectedType.value,
        });
        if (selectedFruit.value !== 'all') query.set('fruit_type', selectedFruit.value);
        if (searchText.value.trim()) query.set('search', searchText.value.trim());

        const response = await fetch(`/api/public/nurseries/${encodeURIComponent(props.slug)}?${query.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const result = await response.json().catch(() => null) as PublicNurseryPageResponse | null;

        if (!response.ok || !result) {
            throw new Error(response.status === 404
                ? 'Nursery page nahi mili ya abhi available nahi hai.'
                : 'Page load nahi hui. Dobara try karein.');
        }

        if (requestId !== latestRequest) return;

        brokenImageIds.value = new Set();
        nursery.value = result.data.nursery;
        items.value = result.data.items;
        typeCounts.value = result.data.filters.type_counts;
        fruitTypes.value = result.data.filters.fruit_types;
        currentPage.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
        totalItems.value = result.meta.total;
    } catch (error) {
        if (requestId === latestRequest) {
            errorMessage.value = error instanceof Error ? error.message : 'Page load nahi hui. Dobara try karein.';
        }
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

function chooseType(type: 'plant' | 'budwood'): void {
    if (selectedType.value === type) return;
    selectedType.value = type;
    selectedFruit.value = 'all';
    void loadPage(1);
}

function chooseFruit(fruitType: string): void {
    selectedFruit.value = fruitType;
    void loadPage(1);
}

function searchItems(): void {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { void loadPage(1); }, 300);
}

function clearFilters(): void {
    searchText.value = '';
    selectedFruit.value = 'all';
    void loadPage(1);
}

onMounted(() => loadPage());
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 pb-28 pt-4 sm:px-6 sm:pb-10 sm:pt-6 lg:px-8">
        <header class="flex items-center justify-between gap-3 border-b border-stone-200 pb-4">
            <a href="/" class="flex min-h-11 items-center gap-3" aria-label="Nursery Saathi home">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-hidden="true">✿</span>
                <span><span class="block text-sm font-bold text-emerald-950">Nursery Saathi</span><span class="block text-xs text-stone-600">Plants · Budwood · Direct booking</span></span>
            </a>
            <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="hidden min-h-11 items-center justify-center rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white sm:inline-flex">Call nursery</a>
        </header>

        <section class="grid flex-1 content-start gap-6 py-5 sm:gap-8 sm:py-8">
            <section v-if="nursery" class="relative overflow-hidden rounded-[2rem] bg-emerald-950 px-5 py-6 text-white sm:px-8 sm:py-9">
                <div class="pointer-events-none absolute -right-10 -top-16 size-56 rounded-full border-[28px] border-emerald-800/40 sm:size-72" aria-hidden="true"></div>
                <div class="relative grid gap-4 sm:max-w-2xl">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Fruit plants grown with care</p>
                    <div><h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">{{ nursery.name }}</h1><p v-if="nursery.address" class="mt-2 max-w-xl text-sm leading-6 text-emerald-100">{{ nursery.address }}</p></div>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-emerald-100"><span class="rounded-full bg-white/10 px-3 py-1.5">Fresh nursery stock</span><span class="rounded-full bg-white/10 px-3 py-1.5">Phone par booking</span></div>
                    <a v-if="nursery.phone" :href="`tel:${nursery.phone}`" class="mt-1 hidden min-h-12 w-fit items-center justify-center rounded-xl bg-white px-5 font-bold text-emerald-950 sm:inline-flex">Call {{ nursery.phone }}</a>
                </div>
            </section>

            <section class="grid gap-4" aria-label="Browse nursery catalogue">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between"><div><p class="text-sm font-semibold text-emerald-800">Browse catalogue</p><h2 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">Find your next plant</h2></div><p v-if="!loading && !errorMessage" class="text-sm text-stone-600">{{ totalItems }} {{ selectedType === 'plant' ? 'plant' : 'budwood' }} options</p></div>

                <div class="grid grid-cols-2 gap-2 rounded-2xl bg-stone-100 p-1.5" role="tablist" aria-label="Choose catalogue section">
                    <button type="button" role="tab" :aria-selected="selectedType === 'plant'" class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition" :class="selectedType === 'plant' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="chooseType('plant')"><span aria-hidden="true">🌱</span> Plants <span class="rounded-full px-2 py-0.5 text-xs" :class="selectedType === 'plant' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'">{{ typeCounts.plant }}</span></button>
                    <button type="button" role="tab" :aria-selected="selectedType === 'budwood'" class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition" :class="selectedType === 'budwood' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="chooseType('budwood')"><span aria-hidden="true">🪴</span> Budwood <span class="rounded-full px-2 py-0.5 text-xs" :class="selectedType === 'budwood' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'">{{ typeCounts.budwood }}</span></button>
                </div>

                <div class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
                    <label class="relative block"><span class="sr-only">Search varieties</span><span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg text-stone-500" aria-hidden="true">⌕</span><input v-model="searchText" type="search" maxlength="150" placeholder="Search variety, e.g. Fuji" class="min-h-12 w-full rounded-xl border border-stone-300 bg-stone-50 pl-11 pr-4 text-base outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/15" @input="searchItems"></label>
                    <div class="flex gap-2 overflow-x-auto pb-1" aria-label="Filter by fruit type"><button type="button" class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-bold" :class="selectedFruit === 'all' ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'" @click="chooseFruit('all')">All {{ selectedType === 'plant' ? 'plants' : 'budwood' }}</button><button v-for="fruitType in fruitTypes" :key="fruitType" type="button" class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-semibold capitalize" :class="selectedFruit === fruitType ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'" @click="chooseFruit(fruitType)">{{ fruitType }}</button></div>
                </div>
            </section>

            <div v-if="loading" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" role="status" aria-label="Loading catalogue"><div v-for="skeleton in 6" :key="skeleton" class="overflow-hidden rounded-2xl border border-stone-200 bg-white"><div class="aspect-[4/3] animate-pulse bg-emerald-50"></div><div class="grid gap-3 p-4"><div class="h-4 w-2/3 animate-pulse rounded bg-stone-100"></div><div class="h-12 animate-pulse rounded-xl bg-stone-100"></div></div></div></div>

            <div v-else-if="errorMessage" class="grid gap-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-8 text-center" role="alert"><p class="text-sm leading-6 text-red-900">{{ errorMessage }}</p><button type="button" class="min-h-12 justify-self-center rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="loadPage(currentPage)">Try again</button></div>

            <section v-else-if="items.length === 0" class="grid justify-items-center gap-3 rounded-3xl border border-dashed border-stone-300 bg-white px-5 py-10 text-center sm:py-14">
                <span class="grid size-16 place-items-center rounded-full bg-emerald-50 text-3xl" aria-hidden="true">{{ selectedType === 'plant' ? '🌱' : '🪴' }}</span>
                <div><h3 class="font-bold text-stone-950">{{ searchText || selectedFruit !== 'all' ? 'Is search mein items nahi mile' : `Abhi ${selectedType === 'plant' ? 'plants' : 'budwood'} available nahi hain` }}</h3><p class="mt-1 text-sm text-stone-600">Search badlein ya nursery se seedha poochhein.</p></div>
                <button v-if="searchText || selectedFruit !== 'all'" type="button" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold" @click="clearFilters">Clear filters</button>
                <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white">Call nursery</a>
            </section>

            <section v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Available nursery items">
                <article v-for="item in items" :key="item.id" class="group grid content-start overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-lime-50 via-emerald-50 to-amber-50">
                        <img v-if="hasWorkingImage(item)" :src="item.image_url || ''" :alt="`${item.variety.name} ${selectedType === 'plant' ? 'plant' : 'budwood'}`" class="size-full object-cover transition duration-300 group-hover:scale-[1.02]" loading="lazy" decoding="async" @error="markImageBroken(item)">
                        <div v-else class="grid size-full place-content-center justify-items-center gap-2 text-emerald-900" role="img" :aria-label="`Photo for ${item.variety.name} coming soon`"><span class="text-6xl" aria-hidden="true">{{ item.type === 'plant' ? '🌱' : '🪴' }}</span><span class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold">Nursery photo coming soon</span></div>
                        <span class="absolute left-3 top-3 rounded-full bg-white/95 px-3 py-1.5 text-xs font-bold capitalize text-emerald-950 shadow-sm">{{ item.variety.fruit_type }}</span>
                    </div>
                    <div class="grid gap-3 p-4">
                        <div class="flex min-h-12 items-start justify-between gap-3"><div><h3 class="font-bold text-stone-950">{{ item.variety.name }}</h3><p class="mt-1 text-sm text-stone-600">{{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p></div><span class="rounded-lg bg-stone-100 px-2.5 py-1 text-xs font-bold text-stone-700">{{ item.type === 'plant' ? 'Plant' : 'Budwood' }}</span></div>
                        <div class="flex items-end justify-between gap-2 rounded-xl bg-emerald-50 p-3"><div><p class="text-xs font-semibold text-emerald-900">Price per {{ item.unit }}</p><p class="mt-0.5 text-2xl font-extrabold tracking-tight text-emerald-950">₹{{ formatInr(item.price) }}</p></div><span class="text-xs text-emerald-900">Call to book</span></div>
                        <div v-if="item.bundle_price" class="flex items-center justify-between rounded-xl bg-amber-50 px-3 py-2.5"><p class="text-xs font-semibold text-amber-950">{{ item.pieces_per_bundle }} sticks per bundle</p><p class="font-bold text-amber-950">₹{{ formatInr(item.bundle_price) }}</p></div>
                        <p v-if="item.available_months?.length" class="text-xs leading-5 text-stone-600">Available: {{ item.available_months.map((month) => monthNames[month - 1]).join(', ') }}</p>
                        <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-emerald-800 px-4 text-sm font-bold text-emerald-900 transition hover:bg-emerald-50">Call to book</a>
                    </div>
                </article>
            </section>

            <nav v-if="!loading && !errorMessage && totalItems > 0" class="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between" aria-label="Available item pages">
                <p class="text-center text-sm text-stone-600 sm:text-left">Showing {{ firstItem }}–{{ lastItem }} of {{ totalItems }}</p>
                <div class="grid grid-cols-2 gap-2"><button type="button" :disabled="currentPage === 1" class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40" @click="loadPage(currentPage - 1)">Previous</button><button type="button" :disabled="currentPage === lastPage" class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40" @click="loadPage(currentPage + 1)">Next</button></div>
            </nav>
        </section>

        <a v-if="nursery?.phone" :href="`tel:${nursery.phone}`" class="fixed inset-x-4 bottom-4 z-30 flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-emerald-800 px-5 font-bold text-white shadow-xl ring-4 ring-white sm:hidden">Call {{ nursery.name }}<span aria-hidden="true">·</span>{{ nursery.phone }}</a>
    </main>
</template>
