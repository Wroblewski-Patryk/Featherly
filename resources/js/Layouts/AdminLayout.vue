<script setup>
import { ref, nextTick, onMounted, onBeforeUnmount, watch, computed, markRaw } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useTranslations } from '@/Composables/useTranslations';
import ThemeStyleProvider from '@/Components/ThemeStyleProvider.vue';
import ToastContainer from '@/Components/ToastContainer.vue';
import { PhFileText, PhFeather, PhCards, PhTextbox, PhPaintRoller, PhCube, PhLayout, PhList, PhImageSquare, PhGlobe, PhTranslate, PhGearSix, PhBell, PhCaretLeft, PhCaretRight, PhSun, PhMoon, PhPalette, PhUser, PhUsers, PhSignOut, PhLifebuoy, PhPlus, PhCaretDown, PhMagnifyingGlass, PhX } from '@phosphor-icons/vue';
import SidebarGroup from '@/Components/Admin/Sidebar/SidebarGroup.vue';
import SidebarItem from '@/Components/Admin/Sidebar/SidebarItem.vue';
import SidebarChild from '@/Components/Admin/Sidebar/SidebarChild.vue';
import GlobalSearchDropdown from '@/features/admin/shared/components/GlobalSearchDropdown.vue';
import TopbarDropdown from '@/features/admin/shared/components/TopbarDropdown.vue';

defineProps({
    editor: Boolean,
    fullWidth: Boolean,
});

// Themes supported in our DaisyUI configuration
const themesList = ['light', 'dark', 'emerald', 'corporate', 'retro', 'cyberpunk', 'dracula'];
const currentTheme = ref('light');
const isSidebarCollapsed = ref(false);
const isDesktop = ref(false);
const isMobileNavOpen = ref(false);
const isMobileSearchOpen = ref(false);
const sidebarCollapsed = computed(() => isDesktop.value && isSidebarCollapsed.value);
const navTrigger = ref(null);
const navClose = ref(null);
const navList = ref(null);
const searchTrigger = ref(null);
const globalSearch = ref(null);
let desktopMedia;

const updateDesktop = ({ matches }) => {
    isDesktop.value = matches;
    if (matches) {
        isMobileNavOpen.value = false;
        isMobileSearchOpen.value = false;
    }
};

async function openMobileNavigation() {
    isMobileSearchOpen.value = false;
    isMobileNavOpen.value = true;
    await nextTick();
    navClose.value?.focus();
}

async function closeMobileNavigation() {
    if (!isMobileNavOpen.value) return;
    isMobileNavOpen.value = false;
    await nextTick();
    navTrigger.value?.focus();
}

function onNavigationClick(event) {
    if (event.target instanceof Element && event.target.closest('a[href]')) closeMobileNavigation();
}

async function toggleMobileSearch() {
    isMobileSearchOpen.value = !isMobileSearchOpen.value;
    await nextTick();
    if (isMobileSearchOpen.value) globalSearch.value?.focus();
    else searchTrigger.value?.focus();
}

onMounted(() => {
    desktopMedia = window.matchMedia('(min-width: 64rem)');
    updateDesktop(desktopMedia);
    desktopMedia.addEventListener('change', updateDesktop);
    // Check localStorage for a saved theme
    const savedTheme = localStorage.getItem('admin-theme');

    if (savedTheme && themesList.includes(savedTheme)) {
        currentTheme.value = savedTheme;
    } else {
        // Fallback to media query preference if available, else 'light'
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            currentTheme.value = 'dark';
        }
    }

    // Apply theme
    applyTheme(currentTheme.value);

    // Sidebar state
    const savedSidebar = localStorage.getItem('admin-sidebar-collapsed');
    if (savedSidebar) {
        isSidebarCollapsed.value = savedSidebar === 'true';
    }
});

onBeforeUnmount(() => desktopMedia?.removeEventListener('change', updateDesktop));

watch(currentTheme, (newTheme) => {
    applyTheme(newTheme);
    localStorage.setItem('admin-theme', newTheme);
});

watch(isSidebarCollapsed, (newVal) => {
    localStorage.setItem('admin-sidebar-collapsed', newVal);
});

import { useToastStore } from '@/Stores/useToastStore';
import { navigation } from '@/features/admin/shared/config/adminNav.config';
import { isAdminNavItemActive, visibleAdminNavigation } from '@/features/admin/shared/config/adminNavMatch';

const toast = useToastStore();
const page = usePage();
const { t } = useTranslations();
const canSearch = computed(() => page.props.auth?.can_search === true);
const languageOptions = computed(() => (page.props.panel_languages ?? page.props.languages ?? []).filter(language => language?.code));

watch(() => page.props.flash, (flash) => {
    if (flash?.success) toast.success(t(flash.success));
    if (flash?.error) toast.error(t(flash.error));
    if (flash?.warning) toast.warning(t(flash.warning));
    if (flash?.info) toast.info(t(flash.info));
}, { deep: true, immediate: true });

function applyTheme(themeName) {
    document.documentElement.setAttribute('data-theme', themeName);
}

const navConfig = computed(() => visibleAdminNavigation(navigation(t), page.props.auth?.user?.role === 'admin'
    ? { can_manage_content: true, can_manage_settings: true, can_manage_users: true }
    : page.props.auth?.user?.permissions));
const navPath = computed(() => page.url.split(/[?#]/, 1)[0]);

watch(navPath, () => {
    isMobileNavOpen.value = false;
    isMobileSearchOpen.value = false;
});

function revealActiveNavigation() {
    const list = navList.value;
    if (!list || !(isDesktop.value || isMobileNavOpen.value)) return;

    const section = list.querySelector('[data-active-section]');
    if (!section) return;
    const details = section.querySelector('details');
    if (details) details.open = true;
    const target = section.querySelector('[aria-current="page"]') ?? details?.querySelector('summary') ?? section;
    const bounds = list.getBoundingClientRect();
    const item = target.getBoundingClientRect();
    const inset = 8;

    // Adjust only the sidebar scroll area, never the page or the keyboard focus.
    if (item.top < bounds.top + inset) {
        list.scrollTop += item.top - bounds.top - inset;
    } else if (item.bottom > bounds.bottom - inset) {
        list.scrollTop += item.bottom - bounds.bottom + inset;
    }
}

watch([navPath, isDesktop, isMobileNavOpen, sidebarCollapsed], revealActiveNavigation, { flush: 'post' });

const isItemActive = (item) => isAdminNavItemActive(navPath.value, item);

const adminTitle = computed(() => {
    const brand = t(page.props.seo_settings?.site_name) || 'Featherly';
    const separator = (page.props.seo_settings?.title_separator || ' - ').trim();
    const sep = ` ${separator} `;

    const adminSeo = page.props.admin_seo || {};
    const moduleLabel = adminSeo.module_label;
    const actionLabel = adminSeo.action_label;

    // Try to find entity name in props (many edit pages pass the object)
    let entityName = null;
    const entity = page.props.post || page.props.page || page.props.project || page.props.template || page.props.user;
    if (entity) {
        // Handle translatable title or simple title/name/label
        entityName = (entity.title && typeof entity.title === 'object' ? t(entity.title) : entity.title)
                    || entity.name
                    || entity.label
                    || (entity.id && !isNaN(entity.id) ? null : entity.id);
    }

    const parts = [];
    if (entityName) parts.push(entityName);
    if (actionLabel) parts.push(actionLabel);
    if (moduleLabel) parts.push(moduleLabel);
    parts.push(t('admin.seo.admin_panel', 'Admin Panel'));
    parts.push(brand);

    return parts.filter(Boolean).join(sep).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
});

const getFlagCode = (langCode) => {
    const code = langCode?.toLowerCase() || 'en';
    const map = {
        en: 'gb', // United Kingdom flag for English
        ja: 'jp',
        zh: 'cn',
        ko: 'kr',
        cs: 'cz',
        da: 'dk',
        el: 'gr',
        uk: 'ua',
        sv: 'se'
    };
    return map[code] || code;
};

const panelLanguageUrl = (langCode) => {
    const { pathname, search, hash } = window.location;
    const prefix = `/${page.props.locale}/`;
    return pathname.startsWith(prefix)
        ? `/${langCode}/${pathname.slice(prefix.length)}${search}${hash}`
        : route('admin.dashboard.index', { locale: langCode });
};

const userAvatarUrl = computed(() => {
    const user = page.props.auth?.user || {};
    return user.avatar_url || user.avatar || user.profile_photo_url || null;
});
</script>

<template>
    <Head :title="adminTitle" />
    <ThemeStyleProvider />
    <ToastContainer />
    <div class="min-h-screen bg-base-200 text-base-content font-sans">
        <!-- Top Navbar -->
        <div class="navbar bg-base-100/80 backdrop-blur-md shadow-lg border-b border-base-300 z-50 sticky top-0 px-2 sm:px-4"
             :inert="isMobileNavOpen">
            <div class="flex flex-none items-center">
                <button
                    ref="navTrigger"
                    type="button"
                    class="btn btn-ghost btn-square lg:hidden"
                    :aria-label="t('admin.nav.open_menu', 'Open admin menu')"
                    aria-controls="admin-navigation"
                    :aria-expanded="isMobileNavOpen"
                    @click="openMobileNavigation"
                >
                    <PhList aria-hidden="true" class="size-6" />
                </button>
                <Link :href="route('admin.dashboard.index')" aria-label="Featherly" class="inline-flex h-10 w-fit items-center gap-1 rounded-field px-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <div aria-hidden="true" class="h-8 w-8 bg-gradient-to-r from-primary to-accent"
                         style="mask: url('/img/featherly-sygnet.svg') no-repeat center / contain; -webkit-mask: url('/img/featherly-sygnet.svg') no-repeat center / contain; background-size: 160px 100%; background-position: left center;">
                    </div>
                    <span class="hidden sm:inline bg-gradient-to-r from-primary to-accent bg-clip-text text-transparent text-2xl font-normal tracking-wide m-auto pr-1"
                          style="background-size: 160px 100%; background-position: -44px center;">
                        Featherly
                    </span>
                </Link>
            </div>

            <div
                v-if="canSearch && (isDesktop || isMobileSearchOpen)"
                id="admin-global-search"
                class="absolute inset-x-0 top-full justify-center border-b border-base-300 bg-base-100 p-2 shadow-lg lg:static lg:flex lg:flex-1 lg:border-0 lg:bg-transparent lg:px-4 lg:py-0 lg:shadow-none"
                :class="isMobileSearchOpen ? 'flex' : 'hidden'"
                @keydown.esc="isMobileSearchOpen && toggleMobileSearch()"
            >
                <GlobalSearchDropdown ref="globalSearch" />
            </div>

            <div class="ml-auto flex flex-none items-center gap-1 sm:gap-3">
                <button
                    v-if="canSearch"
                    ref="searchTrigger"
                    type="button"
                    class="btn btn-ghost btn-square lg:hidden"
                    :aria-label="isMobileSearchOpen
                        ? t('admin.search.close', 'Close search')
                        : t('admin.search.open', 'Search in admin')"
                    :aria-controls="isMobileSearchOpen ? 'admin-global-search' : undefined"
                    :aria-expanded="isMobileSearchOpen"
                    @click="toggleMobileSearch"
                >
                    <PhX v-if="isMobileSearchOpen" aria-hidden="true" class="size-5" />
                    <PhMagnifyingGlass v-else aria-hidden="true" class="size-5" />
                </button>
                <!-- Language Dropdown -->
                <TopbarDropdown field trigger-class="px-3 gap-2" menu-class="w-52"
                    :label="`${t({ pl: 'Język panelu', en: 'Panel language', de: 'Panelsprache', fr: 'Langue du panneau' })}: ${($page.props.locale || 'en').toUpperCase()}`">
                    <template #trigger>
                        <span :class="['fi', `fi-${getFlagCode($page.props.locale || 'en')}`, 'inline-block', 'w-5', 'h-4', 'rounded-sm', 'shadow-sm']"></span>
                        <span class="hidden text-sm uppercase sm:block">{{ $page.props.locale || 'en' }}</span>
                        <svg class="w-3 h-3 opacity-60 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </template>
                    <li class="menu-title px-4 py-2 opacity-50 text-xs tracking-wider uppercase"><span>{{ t('admin.nav.panel_language', t({ en: 'Panel language', pl: 'Język panelu', de: 'Sprache des Adminbereichs', fr: 'Langue du panneau' })) }}</span></li>
                    <template v-if="languageOptions.length">
                        <li v-for="lang in languageOptions" :key="lang.code">
                            <a :href="panelLanguageUrl(lang.code)" :lang="lang.code" :aria-current="$page.props.locale === lang.code ? 'true' : undefined" :class="['group flex items-center gap-3 py-2 px-3 rounded-box transition-colors', { 'active !bg-primary !text-primary-content': $page.props.locale === lang.code }]">
                                <span :class="['fi', `fi-${getFlagCode(lang.code)}`, 'inline-block', 'w-6', 'h-[18px]', 'rounded-sm', 'transition-transform', 'group-hover:scale-110']"></span>
                                <div class="flex flex-col flex-1">
                                    <span class="text-sm font-semibold leading-none">{{ lang.name }}</span>
                                </div>
                                <svg v-if="$page.props.locale === lang.code" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                            </a>
                        </li>
                    </template>
                </TopbarDropdown>

                <!-- Color Themes Dropdown -->
                <TopbarDropdown field trigger-class="px-3 gap-2" menu-class="w-52"
                    :label="`${t({ pl: 'Motyw', en: 'Theme', de: 'Design', fr: 'Thème' })}: ${currentTheme}`">
                    <template #trigger>
                        <PhPalette weight="regular" class="w-5 h-5" />
                        <span class="hidden text-sm capitalize sm:block">{{ currentTheme }}</span>
                        <svg class="w-3 h-3 opacity-60 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </template>
                    <li class="menu-title px-4 py-2 opacity-50 text-xs tracking-wider uppercase"><span>{{ t('admin.theme.theme', 'Theme') }}</span></li>
                    <li v-for="theme in themesList" :key="theme">
                        <button type="button" :aria-pressed="currentTheme === theme"
                            :class="['group flex w-full items-center gap-3 py-2 px-3 rounded-box text-left transition-colors', { 'active !bg-primary !text-primary-content': currentTheme === theme }]" @click="currentTheme = theme">
                            <span :data-theme="theme" class="flex items-center gap-1.5 rounded-full px-1.5 py-1 bg-base-100/80 border border-base-300/60">
                                <span class="w-2.5 h-2.5 rounded-full bg-primary border border-base-300/50"></span>
                                <span class="w-2.5 h-2.5 rounded-full bg-secondary border border-base-300/50"></span>
                                <span class="w-2.5 h-2.5 rounded-full bg-accent border border-base-300/50"></span>
                            </span>
                            <span class="capitalize flex-1 text-sm font-semibold leading-none">{{ theme }}</span>
                            <svg v-if="currentTheme === theme" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                        </button>
                    </li>
                </TopbarDropdown>

                <!-- Admin Profile/Logout Dropdown -->
                <TopbarDropdown :label="t({ pl: 'Menu konta', en: 'Account menu', de: 'Kontomenü', fr: 'Menu du compte' })"
                    trigger-class="btn-circle h-10 w-10 min-h-10 p-0 ml-1 rounded-full ring ring-primary ring-offset-base-100 ring-offset-1" menu-class="w-56 gap-1">
                    <template #trigger>
                        <div class="w-9 h-9 rounded-full overflow-hidden bg-base-200 text-base-content/70 flex items-center justify-center">
                            <img
                                v-if="userAvatarUrl"
                                :src="userAvatarUrl"
                                :alt="$page.props.auth?.user?.name || 'User avatar'"
                                class="w-full h-full object-cover"
                            />
                            <PhUser v-else weight="regular" class="w-5 h-5" />
                        </div>
                    </template>
                    <li class="menu-title flex flex-col items-start gap-0 p-3 border-b border-base-200/50 mb-1 pointer-events-none">
                        <span class="font-bold text-sm text-base-content w-full whitespace-nowrap overflow-hidden text-ellipsis">{{ $page.props.auth?.user?.name || 'Administrator' }}</span>
                        <span class="text-xs font-normal text-base-content/60 w-full whitespace-nowrap overflow-hidden text-ellipsis mt-1">{{ $page.props.auth?.user?.email || 'admin@example.com' }}</span>
                    </li>
                    <li v-if="$page.props.auth?.user?.permissions?.can_manage_users || $page.props.auth?.user?.role === 'admin'"><Link :href="route('admin.users.edit', $page.props.auth.user.id)"><PhUser weight="regular" class="w-4 h-4 text-base-content/70" /> {{ t('admin.nav.my_profile', 'My Profile') }}</Link></li>
                    <li v-if="$page.props.auth?.user?.permissions?.can_manage_settings"><Link :href="route('admin.settings.index')"><PhGearSix weight="regular" class="w-4 h-4 text-base-content/70" /> {{ t('admin.nav.account_settings', 'Account Settings') }}</Link></li>
                    <li><Link href="#"><PhLifebuoy weight="regular" class="w-4 h-4 text-base-content/70" /> {{ t('admin.nav.support', 'Support') }}</Link></li>
                    <div class="h-[1px] bg-base-200 my-1 mx-2"></div>
                    <li><Link :href="route('auth.logout')" method="post" as="button" class="w-full text-left text-error hover:bg-error/10 hover:text-error"><PhSignOut weight="regular" class="w-4 h-4" /> {{ t('admin.nav.logout', 'Logout') }}</Link></li>
                </TopbarDropdown>
            </div>
        </div>

        <div class="flex h-[calc(100dvh-4rem)] min-h-0">
            <!-- Sidebar Navigation -->
            <div class="drawer lg:drawer-open w-full flex-1 relative min-h-0 grid-rows-[minmax(0,1fr)]" :class="isMobileNavOpen ? 'z-[60]' : 'z-40'">
                <input v-model="isMobileNavOpen" type="checkbox" class="drawer-toggle" tabindex="-1" aria-hidden="true" />
                <div class="drawer-side h-dvh lg:static lg:h-full lg:overflow-visible">
                    <div class="drawer-overlay lg:hidden" aria-hidden="true" @click="closeMobileNavigation"></div>

                    <nav
                        id="admin-navigation"
                        class="relative flex h-full flex-col bg-base-100 shadow-xl lg:bg-base-100/80 lg:shadow-none lg:transition-[width] lg:duration-300"
                        :class="sidebarCollapsed ? 'w-20' : 'w-64 max-w-[calc(100vw-2rem)]'"
                        :aria-label="t('admin.nav.navigation', 'Admin navigation')"
                        :inert="!isDesktop && !isMobileNavOpen"
                        @keydown.esc="closeMobileNavigation"
                        @click="onNavigationClick"
                    >
                        <div class="flex shrink-0 items-center justify-between border-b border-base-300 px-3 py-2 lg:hidden">
                            <span class="text-sm font-semibold">{{ t('admin.nav.navigation', 'Admin navigation') }}</span>
                            <button
                                ref="navClose"
                                type="button"
                                class="btn btn-ghost btn-square"
                                :aria-label="t('admin.nav.close_menu', 'Close admin menu')"
                                @click="closeMobileNavigation"
                            >
                                <PhX aria-hidden="true" class="size-5" />
                            </button>
                        </div>
                        <!-- Toggle Button -->
                        <button
                            type="button"
                            :aria-label="sidebarCollapsed
                                ? t('admin.nav.open_menu', 'Open admin menu')
                                : t('admin.nav.close_menu', 'Close admin menu')"
                            :aria-expanded="!sidebarCollapsed"
                            @click="isSidebarCollapsed = !isSidebarCollapsed"
                            class="hidden lg:flex absolute top-6 right-0 translate-x-1/2 btn btn-circle btn-sm bg-base-100 border-base-200 shadow-sm z-50 transition-transform duration-300 hover:bg-base-200 hover:scale-110">
                            <PhCaretRight v-if="isSidebarCollapsed" weight="bold" class="w-4 h-4 text-base-content/70" />
                            <PhCaretLeft v-else weight="bold" class="w-4 h-4 text-base-content/70" />
                        </button>

                        <ul ref="navList" class="menu min-h-0 w-full flex-1 px-0 py-3 backdrop-blur-md text-base-content border-r border-base-200 gap-0.5 overflow-y-auto overflow-x-hidden flex-nowrap"
                            :class="{ '[&_details_summary::after]:hidden': sidebarCollapsed }">

                            <!-- Sidebar content here -->
                            <!-- Dynamic Sidebar Content -->
                            <template v-for="group in navConfig" :key="group.title">
                                <SidebarGroup
                                    :title="group.title"
                                    :collapsed="sidebarCollapsed"
                                />

                                <template v-for="item in group.items" :key="item.route">
                                    <SidebarItem
                                        :item="item"
                                        :collapsed="sidebarCollapsed"
                                        :isActive="isItemActive(item)"
                                    >
                                        <SidebarChild
                                            v-for="child in item.children"
                                            :key="child.route"
                                            :child="child"
                                            :isActive="isItemActive(child)"
                                            :collapsed="sidebarCollapsed"
                                            :color="item.color || 'primary'"
                                        />
                                    </SidebarItem>
                                </template>
                            </template>
                        </ul>
                    </nav>
                </div>

                <!-- Main Content Area -->
                <div class="drawer-content flex flex-col min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto pt-0 shadow-inner bg-base-200"
                    :class="{ '[scrollbar-gutter:stable]': !editor }" :inert="isMobileNavOpen" scroll-region>
                    <slot name="header" />
                    <main class="p-4 lg:p-8 flex-grow max-h-full" :class="{ 'max-w-7xl mx-auto w-full': !fullWidth }">
                        <slot />
                    </main>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Transposition animations or other specific styles */
.menu li > a.active {
    background-color: transparent;
}

/* The drawer must become focusable as soon as its opening animation starts. */
.drawer-side {
    transition-property: opacity;
}

/* Custom scrollbar for sidebar */
.drawer-side .menu::-webkit-scrollbar {
    width: 4px;
}
.drawer-side .menu::-webkit-scrollbar-track {
    background: transparent;
}
.drawer-side .menu::-webkit-scrollbar-thumb {
    background: hsl(var(--bc) / 0.1);
    border-radius: 10px;
}
.drawer-side .menu::-webkit-scrollbar-thumb:hover {
    background: hsl(var(--bc) / 0.2);
}

/* Tooltip replacement for collapsed state icons if needed */
</style>
