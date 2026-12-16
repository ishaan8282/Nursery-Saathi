<script setup lang="ts">
    import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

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

    const carouselSlides = [
        { emoji: '🌱', title: 'Fresh fruit plants', text: 'Har plant nursery mein care ke saath taiyar hota hai. Variety, age aur rate catalogue mein pehle hi check karein.', classes: 'from-emerald-800 to-emerald-950' },
        { emoji: '🪴', title: 'Budwood sticks in season', text: 'Grafting ke liye selected budwood sticks. Kaunsi variety kis mahine mein milegi, catalogue mein saaf diya hai.', classes: 'from-lime-800 to-emerald-950' },
        { emoji: '📞', title: 'Phone par booking pakki', text: 'Plant pasand aaya? Nursery ko seedha call karein aur booking pakki karein — koi online jhanjhat nahi.', classes: 'from-teal-800 to-emerald-950' },
        { emoji: '₹', title: 'Seedhe nursery rates', text: 'Har plant aur budwood bundle ka daam catalogue mein khula hai. Beech mein koi commission ya chhupa charge nahi.', classes: 'from-amber-700 to-emerald-950' },
        { emoji: '🍎', title: 'Sahi season, sahi stock', text: 'Har item par available months diye hain, taaki aapko sahi season mein fresh stock hi mile.', classes: 'from-cyan-900 to-emerald-950' },
    ];
    const slidePosition = ref(1);
    const carouselTrack = ref<HTMLElement | null>(null);
    const carouselPaused = ref(false);
    const touchStartX = ref<number | null>(null);
    let autoSlideTimer: ReturnType<typeof setInterval> | undefined;

    const displaySlides = computed(() => [
        { ...carouselSlides[carouselSlides.length - 1], key: 'clone-last', clone: true },
        ...carouselSlides.map((slide) => ({ ...slide, key: slide.title, clone: false })),
        { ...carouselSlides[0], key: 'clone-first', clone: true },
    ]);
    const currentRealSlide = computed(() => {
        const total = carouselSlides.length;
        return (((slidePosition.value - 1) % total) + total) % total;
    });

    function startAutoSlide(): void {
        stopAutoSlide();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        autoSlideTimer = setInterval(nextSlide, 3000);
    }

    function stopAutoSlide(): void {
        if (autoSlideTimer !== undefined) {
            clearInterval(autoSlideTimer);
            autoSlideTimer = undefined;
        }
    }

    function pauseCarousel(): void {
        carouselPaused.value = true;
        stopAutoSlide();
    }

    function resumeCarousel(): void {
        carouselPaused.value = false;
        startAutoSlide();
    }

    function nextSlide(): void {
        settleOnClone();
        slidePosition.value += 1;
    }

    function snapToRealSlide(position: number): void {
        slidePosition.value = position;
        const track = carouselTrack.value;
        if (track === null) return;
        track.style.transition = 'none';
        track.style.transform = `translateX(-${position * 100}%)`;
        void track.offsetHeight;
        track.style.transition = '';
    }

    function settleOnClone(): void {
        if (slidePosition.value === 0) {
            snapToRealSlide(carouselSlides.length);
        } else if (slidePosition.value === carouselSlides.length + 1) {
            snapToRealSlide(1);
        }
    }

    function moveCarouselBy(delta: number): void {
        settleOnClone();
        slidePosition.value += delta;
        startAutoSlide();
    }

    function goToSlide(index: number): void {
        settleOnClone();
        slidePosition.value = index + 1;
        startAutoSlide();
    }

    function onSlideTransitionEnd(event: TransitionEvent): void {
        if (event.propertyName === 'transform') {
            settleOnClone();
        }
    }

    function onSlideTouchStart(event: TouchEvent): void {
        touchStartX.value = event.touches[0]?.clientX ?? null;
    }

    function onSlideTouchEnd(event: TouchEvent): void {
        if (touchStartX.value === null) return;
        const deltaX = (event.changedTouches[0]?.clientX ?? touchStartX.value) - touchStartX.value;
        touchStartX.value = null;
        if (Math.abs(deltaX) < 40) return;
        moveCarouselBy(deltaX < 0 ? 1 : -1);
    }

    function onCarouselVisibilityChange(): void {
        if (document.hidden) {
            stopAutoSlide();
        } else {
            startAutoSlide();
        }
    }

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
            startAutoSlide();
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

    const fruitEmojis: Record<string, string> = {
        apple: '🍎',
        apricot: '🍑',
        cherry: '🍒',
        kiwi: '🥝',
        lemon: '🍋',
        mango: '🥭',
        orange: '🍊',
        peach: '🍑',
        pear: '🍐',
        persimmon: '🍊',
        plum: '🫐',
    };

    function fruitEmoji(fruitType: string): string {
        return fruitEmojis[fruitType.toLowerCase()] ?? '🌿';
    }

    function whatsappLink(phone: string, message: string): string {
        let digits = phone.replace(/\D/g, '');
        if (digits.length === 10) {
            digits = `91${digits}`;
        } else if (digits.length === 11 && digits.startsWith('0')) {
            digits = `91${digits.slice(1)}`;
        }
        return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
    }

    const shareLink = computed(() => `https://wa.me/?text=${encodeURIComponent(`${nursery.value?.name ?? 'Nursery'} ka catalogue dekhein: ${window.location.href}`)}`);

    const lightboxItem = ref<PublicItem | null>(null);

    function itemShareLink(item: PublicItem): string {
        const text = `${item.variety.name} ${item.type === 'plant' ? 'plant' : 'budwood'} — ₹${formatInr(item.price)} per ${item.unit}`;
        return `https://wa.me/?text=${encodeURIComponent(`${text}\n${window.location.href}`)}`;
    }

    function openLightbox(item: PublicItem): void {
        lightboxItem.value = item;
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox(): void {
        lightboxItem.value = null;
        document.body.style.overflow = '';
    }

    function onLightboxKeydown(event: KeyboardEvent): void {
        if (event.key === 'Escape') {
            closeLightbox();
        }
    }

    onMounted(() => {
        void loadPage();
        document.addEventListener('visibilitychange', onCarouselVisibilityChange);
        document.addEventListener('keydown', onLightboxKeydown);
    });

    onBeforeUnmount(() => {
        stopAutoSlide();
        closeLightbox();
        document.removeEventListener('visibilitychange', onCarouselVisibilityChange);
        document.removeEventListener('keydown', onLightboxKeydown);
    });
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 pb-28 pt-4 sm:px-6 sm:pb-10 sm:pt-6 lg:px-8">
        <header class="sticky top-0 z-40 flex items-center justify-between gap-3 border-b border-stone-200 bg-stone-50/90 pb-4 pt-2 backdrop-blur">
            <a
                href="/"
                class="flex min-h-11 items-center gap-3"
                aria-label="Nursery Saathi home"
            >
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white"
                    aria-hidden="true"
                >✿</span>
                <span><span class="block text-sm font-bold text-emerald-950">Nursery Saathi</span><span class="block text-xs text-stone-600">Plants · Budwood · Direct booking</span></span>
            </a>
            <div class="flex items-center gap-2">
                <a
                    :href="shareLink"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-stone-300 px-3 text-sm font-bold text-stone-800"
                    aria-label="Is nursery page ko WhatsApp par share karein"
                ><span aria-hidden="true">📤</span>Share</a>
                <a
                    v-if="nursery?.phone"
                    :href="`tel:${nursery.phone}`"
                    class="hidden min-h-11 items-center justify-center rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white sm:inline-flex"
                >Call nursery</a>
            </div>
        </header>

        <section class="grid flex-1 content-start gap-6 py-5 sm:gap-8 sm:py-8">
            <section
                v-if="nursery"
                class="relative overflow-hidden rounded-[2rem] bg-emerald-950 text-white"
            >
                <div
                    class="pointer-events-none absolute -right-10 -top-16 size-56 rounded-full border-[28px] border-emerald-800/40 sm:size-72"
                    aria-hidden="true"
                ></div>
                <div class="relative grid gap-4 px-5 pt-6 sm:max-w-2xl sm:px-8 sm:pt-8">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Fruit plants grown with care</p>
                    <div>
                        <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">{{ nursery.name }}</h1>
                        <p
                            v-if="nursery.address"
                            class="mt-2 max-w-xl text-sm leading-6 text-emerald-100"
                        >{{ nursery.address }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-emerald-100"><span
                            v-if="typeCounts.plant + typeCounts.budwood > 0"
                            class="rounded-full bg-white/10 px-3 py-1.5"
                        >{{ typeCounts.plant + typeCounts.budwood }} options available</span><span
                            v-else
                            class="rounded-full bg-white/10 px-3 py-1.5"
                        >Fresh nursery stock</span><span class="rounded-full bg-white/10 px-3 py-1.5">Phone par booking</span></div>
                    <div
                        v-if="nursery.phone"
                        class="mt-1 hidden flex-wrap gap-2 sm:flex"
                    >
                        <a
                            :href="`tel:${nursery.phone}`"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl bg-white px-5 font-bold text-emerald-950"
                        >Call {{ nursery.phone }}</a>
                        <a
                            :href="whatsappLink(nursery.phone, 'Namaste, mujhe nursery ke plants/budwood ke baare mein jaankari chahiye.')"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#25d366] px-5 font-bold text-white"
                        ><span aria-hidden="true">💬</span>WhatsApp karein</a>
                    </div>
                </div>

                <div
                    class="relative mt-6"
                    role="region"
                    aria-roledescription="carousel"
                    aria-label="Nursery highlights"
                    @mouseenter="pauseCarousel"
                    @mouseleave="resumeCarousel"
                    @focusin="pauseCarousel"
                    @focusout="resumeCarousel"
                    @touchstart.passive="onSlideTouchStart"
                    @touchend.passive="onSlideTouchEnd"
                >
                    <div
                        class="absolute inset-x-0 top-0 z-10 h-[3px] bg-white/15"
                        aria-hidden="true"
                    >
                        <div
                            :key="currentRealSlide"
                            class="h-full origin-left bg-white/80 animate-carousel-progress"
                            :class="carouselPaused ? '[animation-play-state:paused]' : ''"
                        ></div>
                    </div>
                    <div class="overflow-hidden">
                        <div
                            ref="carouselTrack"
                            class="flex transition-transform duration-500 ease-out motion-reduce:transition-none"
                            :style="{ transform: `translateX(-${slidePosition * 100}%)` }"
                            @transitionend="onSlideTransitionEnd"
                        >
                            <article
                                v-for="(slide, index) in displaySlides"
                                :key="slide.key"
                                class="w-full shrink-0 bg-gradient-to-br px-5 pb-12 pt-7 sm:px-8 sm:pt-8"
                                :class="slide.classes"
                                role="group"
                                aria-roledescription="slide"
                                :aria-label="slide.clone ? undefined : `${index} of ${carouselSlides.length}`"
                                :aria-hidden="slide.clone || index - 1 !== currentRealSlide"
                            >
                                <div class="flex items-center gap-4 sm:mx-12 sm:gap-5">
                                    <span
                                        class="shrink-0 text-5xl font-extrabold sm:text-6xl"
                                        aria-hidden="true"
                                    >{{ slide.emoji }}</span>
                                    <div>
                                        <h2 class="text-xl font-extrabold tracking-tight sm:text-2xl">{{ slide.title }}</h2>
                                        <p class="mt-1.5 max-w-xl text-sm leading-6 text-white/85">{{ slide.text }}</p>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="absolute left-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-2xl leading-none backdrop-blur transition hover:bg-white/30 sm:grid"
                        aria-label="Previous slide"
                        @click="moveCarouselBy(-1)"
                    ><span aria-hidden="true">‹</span></button>
                    <button
                        type="button"
                        class="absolute right-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-2xl leading-none backdrop-blur transition hover:bg-white/30 sm:grid"
                        aria-label="Next slide"
                        @click="moveCarouselBy(1)"
                    ><span aria-hidden="true">›</span></button>
                    <div class="absolute inset-x-0 bottom-2.5 flex justify-center">
                        <button
                            v-for="(slide, index) in carouselSlides"
                            :key="slide.title"
                            type="button"
                            class="grid h-8 w-8 place-items-center"
                            :aria-label="`Slide ${index + 1}: ${slide.title}`"
                            :aria-current="index === currentRealSlide"
                            @click="goToSlide(index)"
                        ><span
                                class="block h-2.5 rounded-full transition-all duration-300"
                                :class="index === currentRealSlide ? 'w-7 bg-white' : 'w-2.5 bg-white/40'"
                            ></span></button>
                    </div>
                    <span
                        class="absolute bottom-4 right-5 text-xs font-bold tracking-wide text-white/85"
                        aria-hidden="true"
                    >{{ currentRealSlide + 1 }} / {{ carouselSlides.length }}</span>
                </div>
            </section>

            <section
                class="grid gap-4"
                aria-label="Browse nursery catalogue"
            >
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-emerald-800">Browse catalogue</p>
                        <h2 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">Find your next plant</h2>
                    </div>
                    <p
                        v-if="!loading && !errorMessage"
                        class="text-sm text-stone-600"
                    >{{ totalItems }} {{ selectedType === 'plant' ? 'plant' : 'budwood' }} options</p>
                </div>

                <div
                    class="grid grid-cols-2 gap-2 rounded-2xl bg-stone-100 p-1.5"
                    role="tablist"
                    aria-label="Choose catalogue section"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedType === 'plant'"
                        class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition"
                        :class="selectedType === 'plant' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                        @click="chooseType('plant')"
                    ><span aria-hidden="true">🌱</span> Plants <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="selectedType === 'plant' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'"
                        >{{ typeCounts.plant }}</span></button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedType === 'budwood'"
                        class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition"
                        :class="selectedType === 'budwood' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                        @click="chooseType('budwood')"
                    ><span aria-hidden="true">🪴</span> Budwood <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="selectedType === 'budwood' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'"
                        >{{ typeCounts.budwood }}</span></button>
                </div>

                <div class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
                    <label class="relative block"><span class="sr-only">Search varieties</span><span
                            class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg text-stone-500"
                            aria-hidden="true"
                        >⌕</span><input
                            v-model="searchText"
                            type="search"
                            maxlength="150"
                            placeholder="Search variety, e.g. Fuji"
                            class="min-h-12 w-full rounded-xl border border-stone-300 bg-stone-50 pl-11 pr-4 text-base outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/15"
                            @input="searchItems"
                        ></label>
                    <div
                        class="flex gap-2 overflow-x-auto pb-1"
                        aria-label="Filter by fruit type"
                    ><button
                            type="button"
                            class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-bold"
                            :class="selectedFruit === 'all' ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                            @click="chooseFruit('all')"
                        >All {{ selectedType === 'plant' ? 'plants' : 'budwood' }}</button><button
                            v-for="fruitType in fruitTypes"
                            :key="fruitType"
                            type="button"
                            class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-semibold capitalize"
                            :class="selectedFruit === fruitType ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                            @click="chooseFruit(fruitType)"
                        ><span aria-hidden="true">{{ fruitEmoji(fruitType) }}</span> {{ fruitType }}</button></div>
                </div>
            </section>

            <div
                v-if="loading"
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                role="status"
                aria-label="Loading catalogue"
            >
                <div
                    v-for="skeleton in 6"
                    :key="skeleton"
                    class="overflow-hidden rounded-2xl border border-stone-200 bg-white"
                >
                    <div class="aspect-[4/3] animate-pulse bg-emerald-50"></div>
                    <div class="grid gap-3 p-4">
                        <div class="h-4 w-2/3 animate-pulse rounded bg-stone-100"></div>
                        <div class="h-12 animate-pulse rounded-xl bg-stone-100"></div>
                    </div>
                </div>
            </div>

            <div
                v-else-if="errorMessage"
                class="grid gap-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-8 text-center"
                role="alert"
            >
                <p class="text-sm leading-6 text-red-900">{{ errorMessage }}</p><button
                    type="button"
                    class="min-h-12 justify-self-center rounded-xl bg-emerald-800 px-5 font-bold text-white"
                    @click="loadPage(currentPage)"
                >Try again</button>
            </div>

            <section
                v-else-if="items.length === 0"
                class="grid justify-items-center gap-3 rounded-3xl border border-dashed border-stone-300 bg-white px-5 py-10 text-center sm:py-14"
            >
                <span
                    class="grid size-16 place-items-center rounded-full bg-emerald-50 text-3xl"
                    aria-hidden="true"
                >{{ selectedType === 'plant' ? '🌱' : '🪴' }}</span>
                <div>
                    <h3 class="font-bold text-stone-950">{{ searchText || selectedFruit !== 'all' ? 'Is search mein items nahi mile' : `Abhi ${selectedType === 'plant' ? 'plants' : 'budwood'} available nahi hain` }}</h3>
                    <p class="mt-1 text-sm text-stone-600">Search badlein ya nursery se seedha poochhein.</p>
                </div>
                <button
                    v-if="searchText || selectedFruit !== 'all'"
                    type="button"
                    class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold"
                    @click="clearFilters"
                >Clear filters</button>
                <a
                    v-if="nursery?.phone"
                    :href="`tel:${nursery.phone}`"
                    class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white"
                >Call nursery</a>
                <a
                    v-if="nursery?.phone"
                    :href="whatsappLink(nursery.phone, 'Namaste, mujhe nursery ke plants/budwood ke baare mein jaankari chahiye.')"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#25d366] px-5 font-bold text-white"
                ><span aria-hidden="true">💬</span>WhatsApp par poochhein</a>
            </section>

            <section
                v-else
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                aria-label="Available nursery items"
            >
                <article
                    v-for="item in items"
                    :key="item.id"
                    class="group grid content-start overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                >
                    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-lime-50 via-emerald-50 to-amber-50">
                        <img
                            v-if="hasWorkingImage(item)"
                            :src="item.image_url || ''"
                            :alt="`${item.variety.name} ${selectedType === 'plant' ? 'plant' : 'budwood'}`"
                            class="size-full object-cover transition duration-300 group-hover:scale-[1.02]"
                            loading="lazy"
                            decoding="async"
                            @error="markImageBroken(item)"
                        >
                        <div
                            v-else
                            class="grid size-full place-content-center justify-items-center gap-2 text-emerald-900"
                            role="img"
                            :aria-label="`Photo for ${item.variety.name} coming soon`"
                        ><span
                                class="text-6xl"
                                aria-hidden="true"
                            >{{ item.type === 'plant' ? '🌱' : '🪴' }}</span><span class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold">Nursery photo coming soon</span></div>
                        <span class="pointer-events-none absolute left-3 top-3 z-10 rounded-full bg-white/95 px-3 py-1.5 text-xs font-bold capitalize text-emerald-950 shadow-sm"><span aria-hidden="true">{{ fruitEmoji(item.variety.fruit_type) }}</span> {{ item.variety.fruit_type }}</span>
                        <button
                            v-if="hasWorkingImage(item)"
                            type="button"
                            class="absolute inset-0 cursor-zoom-in"
                            :aria-label="`View ${item.variety.name} photo large`"
                            @click="openLightbox(item)"
                        ></button>
                    </div>
                    <div class="grid gap-3 p-4">
                        <div class="flex min-h-12 items-start justify-between gap-3">
                            <div>
                                <h3 class="font-bold text-stone-950">{{ item.variety.name }}</h3>
                                <p class="mt-1 text-sm text-stone-600">{{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p>
                            </div><span class="rounded-lg bg-stone-100 px-2.5 py-1 text-xs font-bold text-stone-700">{{ item.type === 'plant' ? 'Plant' : 'Budwood' }}</span>
                        </div>
                        <div class="flex items-end justify-between gap-2 rounded-xl bg-emerald-50 p-3">
                            <div>
                                <p class="text-xs font-semibold text-emerald-900">Price per {{ item.unit }}</p>
                                <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-emerald-950">₹{{ formatInr(item.price) }}</p>
                            </div><span class="text-xs text-emerald-900">Call to book</span>
                        </div>
                        <div
                            v-if="item.bundle_price"
                            class="flex items-center justify-between rounded-xl bg-amber-50 px-3 py-2.5"
                        >
                            <p class="text-xs font-semibold text-amber-950">{{ item.pieces_per_bundle }} sticks per bundle</p>
                            <p class="font-bold text-amber-950">₹{{ formatInr(item.bundle_price) }}</p>
                        </div>
                        <div
                            v-if="item.available_months?.length"
                            class="flex flex-wrap items-center gap-x-2 gap-y-1"
                        >
                            <span class="text-xs font-semibold text-stone-600">Season:</span>
                            <span
                                class="flex gap-1"
                                role="img"
                                :aria-label="`Available months: ${item.available_months.map((month) => monthNames[month - 1]).join(', ')}`"
                            ><span
                                    v-for="month in 12"
                                    :key="month"
                                    class="size-2 rounded-full"
                                    :class="item.available_months.includes(month) ? 'bg-emerald-600' : 'bg-stone-200'"
                                    :title="monthNames[month - 1]"
                                ></span></span>
                            <span class="text-xs text-stone-600">{{ item.available_months.map((month) => monthNames[month - 1]).join(', ') }}</span>
                        </div>
                        <div
                            v-if="nursery?.phone"
                            class="flex gap-2"
                        >
                            <a
                                :href="`tel:${nursery.phone}`"
                                class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl border border-emerald-800 px-4 text-sm font-bold text-emerald-900 transition hover:bg-emerald-50"
                            >Call to book</a>
                            <a
                                :href="whatsappLink(nursery.phone, `Namaste, mujhe ${item.variety.name} ${item.type === 'plant' ? 'plant' : 'budwood'} ke baare mein jaankari chahiye.`)"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#25d366] px-3 text-sm font-bold text-white"
                                :aria-label="`WhatsApp par ${item.variety.name} ke baare mein poochhein`"
                            ><span aria-hidden="true">💬</span>WhatsApp</a>
                            <a
                                :href="itemShareLink(item)"
                                target="_blank"
                                rel="noopener"
                                class="grid size-11 shrink-0 place-items-center rounded-xl border border-stone-300 text-stone-700"
                                :aria-label="`WhatsApp par ${item.variety.name} share karein`"
                            ><span aria-hidden="true">📤</span></a>
                        </div>
                    </div>
                </article>
            </section>

            <nav
                v-if="!loading && !errorMessage && totalItems > 0"
                class="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between"
                aria-label="Available item pages"
            >
                <p class="text-center text-sm text-stone-600 sm:text-left">Showing {{ firstItem }}–{{ lastItem }} of {{ totalItems }}</p>
                <div class="grid grid-cols-2 gap-2"><button
                        type="button"
                        :disabled="currentPage === 1"
                        class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40"
                        @click="loadPage(currentPage - 1)"
                    >Previous</button><button
                        type="button"
                        :disabled="currentPage === lastPage"
                        class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40"
                        @click="loadPage(currentPage + 1)"
                    >Next</button></div>
            </nav>
        </section>

        <footer class="border-t border-stone-200 pb-2 pt-5 text-center">
            <p class="font-bold text-stone-900">{{ nursery?.name ?? 'Nursery Saathi' }}</p>
            <p
                v-if="nursery?.phone"
                class="mt-1 text-sm text-stone-600"
            >Call: <a
                    :href="`tel:${nursery.phone}`"
                    class="font-semibold text-emerald-800"
                >{{ nursery.phone }}</a></p>
            <p class="mt-2 text-xs text-stone-500">Fresh plants · Budwood sticks · Seedha nursery se booking</p>
        </footer>

        <div
            v-if="lightboxItem"
            class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="`${lightboxItem.variety.name} photo`"
            @click.self="closeLightbox"
        >
            <button
                type="button"
                class="absolute right-4 top-4 grid size-11 place-items-center rounded-full bg-white/15 text-2xl leading-none text-white"
                aria-label="Photo band karein"
                autofocus
                @click="closeLightbox"
            ><span aria-hidden="true">×</span></button>
            <figure class="max-h-full">
                <img
                    :src="lightboxItem.image_url || ''"
                    :alt="`${lightboxItem.variety.name} ${lightboxItem.type === 'plant' ? 'plant' : 'budwood'} photo`"
                    class="max-h-[78vh] w-auto rounded-2xl object-contain"
                    @error="markImageBroken(lightboxItem); closeLightbox()"
                >
                <figcaption class="mt-3 text-center text-sm font-bold text-white">{{ lightboxItem.variety.name }} · {{ lightboxItem.type === 'plant' ? 'Plant' : 'Budwood' }} · ₹{{ formatInr(lightboxItem.price) }}</figcaption>
            </figure>
        </div>

        <a
            v-if="nursery?.phone"
            :href="`tel:${nursery.phone}`"
            class="fixed inset-x-4 bottom-4 z-30 flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-emerald-800 px-5 font-bold text-white shadow-xl ring-4 ring-white sm:hidden"
        >Call {{ nursery.name }}<span aria-hidden="true">·</span>{{ nursery.phone }}</a>
    </main>
</template>
