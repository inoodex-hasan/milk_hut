<script setup>
import { ref } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const props = defineProps({
    settings: Object,
    availableTemplates: {
        type: Array,
        default: () => [],
    },
});

const activeTab = ref('profile');

const popularCurrencies = [
    { code: 'BDT', symbol: '৳', name: 'Bangladeshi Taka', flag: '🇧🇩' },
    { code: 'USD', symbol: '$', name: 'US Dollar', flag: '🇺🇸' },
    { code: 'EUR', symbol: '€', name: 'Euro', flag: '🇪🇺' },
    { code: 'GBP', symbol: '£', name: 'British Pound', flag: '🇬🇧' },
    { code: 'SAR', symbol: '﷼', name: 'Saudi Riyal', flag: '🇸🇦' },
    { code: 'AED', symbol: 'د.إ', name: 'UAE Dirham', flag: '🇦🇪' },
    { code: 'INR', symbol: '₹', name: 'Indian Rupee', flag: '🇮🇳' },
    { code: 'CAD', symbol: '$', name: 'Canadian Dollar', flag: '🇨🇦' },
    { code: 'AUD', symbol: '$', name: 'Australian Dollar', flag: '🇦🇺' },
    { code: 'SGD', symbol: '$', name: 'Singapore Dollar', flag: '🇸🇬' },
    { code: 'MYR', symbol: 'RM', name: 'Malaysian Ringgit', flag: '🇲🇾' },
    { code: 'JPY', symbol: '¥', name: 'Japanese Yen', flag: '🇯🇵' },
];

function selectCurrency(curr) {
    form.currency_code = curr.code;
    form.currency_symbol = curr.symbol;
}

function onCurrencyDropdownChange(event) {
    const selected = popularCurrencies.find(c => c.code === event.target.value);
    if (selected) {
        selectCurrency(selected);
    }
}

const invoiceBgInput = ref(null);
const reportBgInput = ref(null);
const invoiceBgPreview = ref(null);
const reportBgPreview = ref(null);

const form = useForm({
    name: props.settings.name || '',
    brand_tagline: props.settings.brand_tagline || 'Inventory & ERP',
    maintenance_mode: Boolean(props.settings.maintenance_mode),
    maintenance_title: props.settings.maintenance_title || 'System Upgrade in Progress',
    maintenance_message: props.settings.maintenance_message || 'We are performing scheduled maintenance. Please check back shortly.',
    logo: null,
    favicon: null,
    sms_driver: props.settings.sms_driver || 'bulksmsbd',
    bulksmsbd_api_key: props.settings.bulksmsbd_api_key || '',
    bulksmsbd_sender_id: props.settings.bulksmsbd_sender_id || '',
    bulksmsbd_endpoint: props.settings.bulksmsbd_endpoint || 'https://bulksmsbd.net/api/smsapi',
    legal_name: props.settings.legal_name || '',
    email: props.settings.email || '',
    phone: props.settings.phone || '',
    tax_id: props.settings.tax_id || '',
    address_line1: props.settings.address_line1 || '',
    address_line2: props.settings.address_line2 || '',
    city: props.settings.city || '',
    state: props.settings.state || '',
    postal_code: props.settings.postal_code || '',
    country: props.settings.country || '',
    currency_symbol: props.settings.currency_symbol || '৳',
    currency_code: props.settings.currency_code || 'BDT',
    invoice_prefix: props.settings.invoice_prefix || 'INV-',
    po_prefix: props.settings.po_prefix || 'PO-',
    invoice_template: props.settings.invoice_template || 'invoice_pdf1',
    hide_header_on_pad: Boolean(props.settings.hide_header_on_pad),
    invoice_bg: null,
    report_bg: null,
    invoice_margin_top: props.settings.invoice_margin_top ?? 48,
    invoice_margin_bottom: props.settings.invoice_margin_bottom ?? 25,
    report_margin_top: props.settings.report_margin_top ?? 42,
    report_margin_bottom: props.settings.report_margin_bottom ?? 25,
    _method: 'PUT',
});

function handleInvoiceBgChange(e) {
    const file = e.target.files[0];
    if (file) {
        form.invoice_bg = file;
        invoiceBgPreview.value = URL.createObjectURL(file);
    }
}

function handleReportBgChange(e) {
    const file = e.target.files[0];
    if (file) {
        form.report_bg = file;
        reportBgPreview.value = URL.createObjectURL(file);
    }
}

function submit() {
    form.post(route('settings.company.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            invoiceBgPreview.value = null;
            reportBgPreview.value = null;
            if (invoiceBgInput.value) invoiceBgInput.value.value = '';
            if (reportBgInput.value) reportBgInput.value.value = '';
        },
    });
}

const removingLetterhead = ref(null); // 'invoice' | 'report'
const isRemovingLetterhead = ref(false);

function removeInvoiceBg() {
    removingLetterhead.value = 'invoice';
}

function removeReportBg() {
    removingLetterhead.value = 'report';
}

function executeRemoveLetterhead() {
    if (!removingLetterhead.value) return;
    const isInvoice = removingLetterhead.value === 'invoice';
    const targetRoute = isInvoice ? 'settings.company.remove-invoice-bg' : 'settings.company.remove-report-bg';
    isRemovingLetterhead.value = true;
    router.post(route(targetRoute), {}, {
        preserveScroll: true,
        onSuccess: () => {
            if (isInvoice) {
                invoiceBgPreview.value = null;
                if (invoiceBgInput.value) invoiceBgInput.value.value = '';
            } else {
                reportBgPreview.value = null;
                if (reportBgInput.value) reportBgInput.value.value = '';
            }
        },
        onFinish: () => {
            isRemovingLetterhead.value = false;
            removingLetterhead.value = null;
        },
    });
}

function previewInvoiceBg(templateKey = null) {
    const tpl = (typeof templateKey === 'string' && templateKey) ? templateKey : (form.invoice_template || 'invoice_pdf1');
    window.open(route('settings.company.preview-invoice-bg') + '?template=' + tpl, '_blank');
}

function previewReportBg() {
    window.open(route('settings.company.preview-report-bg'), '_blank');
}
</script>

<template>
    <AppLayout>
        <Head title="Company Settings & Branding" />

        <template #header>
            <div class="flex items-center justify-between w-full">
                <div>
                    <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Company Settings & Branding</h1>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Tab Navigation -->
            <div class="flex items-center gap-1.5 sm:gap-2 border-b border-slate-200 overflow-x-auto no-scrollbar scroll-smooth pb-px">
                <button
                    type="button"
                    @click="activeTab = 'profile'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 shrink-0 whitespace-nowrap',
                        activeTab === 'profile'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                    </svg>
                    <span>Organization Identity</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'address'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 shrink-0 whitespace-nowrap',
                        activeTab === 'address'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span>Physical Address</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'maintenance'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 shrink-0 whitespace-nowrap',
                        activeTab === 'maintenance'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-7.1 12.27A2 2 0 004.92 19h14.16a2 2 0 001.73-2.87l-7.1-12.27a2 2 0 00-3.42 0z" />
                    </svg>
                    <span>Maintenance Mode</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'sms'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 shrink-0 whitespace-nowrap',
                        activeTab === 'sms'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                    <span>SMS Gateway</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'localization'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 shrink-0 whitespace-nowrap',
                        activeTab === 'localization'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Currency</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'letterhead'"
                    :class="[
                        'px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-semibold transition border-b-2 -mb-px flex items-center gap-2 relative shrink-0 whitespace-nowrap',
                        activeTab === 'letterhead'
                            ? 'border-indigo-600 text-indigo-600'
                            : 'border-transparent text-slate-500 hover:text-slate-800'
                    ]"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <span>Invoice Templates</span>
                    <span 
                        v-if="settings.invoice_bg_path || settings.report_bg_path" 
                        class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"
                        title="Custom Letterheads Active"
                    ></span>
                </button>
            </div>

            <form @submit.prevent="submit" class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-200/80 shadow-sm space-y-6">
                <!-- Tab 1: Organization Identity -->
                <div v-show="activeTab === 'profile'" class="space-y-4">
                    <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">Business Profile</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Company / Workspace Name *</label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                            <div v-if="form.errors.name" class="text-xs text-rose-500 mt-1">{{ form.errors.name }}</div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Sidebar Tagline</label>
                            <input
                                v-model="form.brand_tagline"
                                type="text"
                                maxlength="80"
                                placeholder="e.g. Inventory & ERP"
                                class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                            <div v-if="form.errors.brand_tagline" class="text-xs text-rose-500 mt-1">{{ form.errors.brand_tagline }}</div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">App / Sidebar Logo</label>
                            <input
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                @change="form.logo = $event.target.files[0]"
                                class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
                            />
                            <img v-if="props.settings.logo_url" :src="props.settings.logo_url" alt="Logo" class="mt-2 h-9 rounded-lg border border-slate-200 p-1 object-contain" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Browser Favicon (.ico / .png)</label>
                            <input
                                type="file"
                                accept=".ico,image/png"
                                @change="form.favicon = $event.target.files[0]"
                                class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
                            />
                            <img v-if="props.settings.favicon_url" :src="props.settings.favicon_url" alt="Favicon" class="mt-2 h-7 w-7 rounded border border-slate-200 p-0.5 object-contain" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Legal Registered Entity Name</label>
                            <input
                                v-model="form.legal_name"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Official Contact Email</label>
                            <input
                                v-model="form.email"
                                type="email"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Customer Service Phone</label>
                            <input
                                v-model="form.phone"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Tax ID / TIN / BIN / VAT Number</label>
                            <input
                                v-model="form.tax_id"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Physical Address -->
                <div v-show="activeTab === 'address'" class="space-y-4">
                    <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">Headquarters Address</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Street Address Line 1</label>
                            <input
                                v-model="form.address_line1"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Street Address Line 2</label>
                            <input
                                v-model="form.address_line2"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">City</label>
                            <input
                                v-model="form.city"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">State / Province / Division</label>
                            <input
                                v-model="form.state"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Postal Code</label>
                            <input
                                v-model="form.postal_code"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Country</label>
                            <input
                                v-model="form.country"
                                type="text"
class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Currency & Prefixes -->
                <div v-show="activeTab === 'localization'" class="space-y-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">Financial Localization & Prefixes</h2>
                        <p class="text-xs text-slate-500 mt-1">Select your organization's primary operating currency or customize symbols for quotes, invoices, and ledgers.</p>
                    </div>

                    <!-- Preset Popular Currencies Picker Card -->
                    <div class="p-4 rounded-2xl bg-slate-50/90 border border-slate-200/90 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Pre-Set Popular Currencies</span>
                                <span class="text-[11px] text-slate-500">Click any preset or pick from the dropdown to automatically apply its standard ISO code and symbol.</span>
                            </div>
                            <!-- Fast Dropdown Selector -->
                            <div class="w-full sm:w-72">
                                <select 
                                    :value="form.currency_code" 
                                    @change="onCurrencyDropdownChange"
                                    class="w-full text-xs font-semibold px-3 py-2 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none shadow-xs"
                                >
                                    <option value="" disabled>-- Select a popular currency --</option>
                                    <option 
                                        v-for="curr in popularCurrencies" 
                                        :key="curr.code" 
                                        :value="curr.code"
                                    >
                                        {{ curr.flag }} {{ curr.name }} — {{ curr.symbol }} ({{ curr.code }})
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Clickable Preset Chips -->
                        <div class="flex flex-wrap gap-2 pt-1">
                            <button
                                v-for="curr in popularCurrencies"
                                :key="curr.code"
                                type="button"
                                @click="selectCurrency(curr)"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border shadow-xs',
                                    form.currency_code === curr.code
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-indigo-600/25 ring-2 ring-indigo-600/30'
                                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100 hover:border-slate-300'
                                ]"
                            >
                                <span class="text-sm leading-none">{{ curr.flag }}</span>
                                <span class="font-bold">{{ curr.symbol }}</span>
                                <span class="text-[11px] opacity-80">{{ curr.code }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Currency Symbol *</label>
                            <input
                                v-model="form.currency_symbol"
                                type="text"
                                required
class="w-full text-base font-bold px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-indigo-500"
                            />
                            <p class="text-[11px] text-slate-400 mt-1">Displayed on screen totals, POS slips, and invoices.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Currency Code (ISO) *</label>
                            <input
                                v-model="form.currency_code"
                                type="text"
                                required
class="w-full text-base font-bold px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-indigo-500 uppercase"
                            />
                            <p class="text-[11px] text-slate-400 mt-1">3-letter standard ISO currency code (e.g., BDT, USD, SAR).</p>
                        </div>

                        <!-- Live Visual Format Preview -->
                        <div class="sm:col-span-2 p-3.5 rounded-xl bg-indigo-50/60 border border-indigo-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2 text-indigo-900 font-medium">
                                <svg class="w-4 h-4 text-indigo-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <span>Live Document Format Preview:</span>
                            </div>
                            <div class="font-bold text-indigo-700 bg-white px-3 py-1.5 rounded-lg border border-indigo-200 shadow-xs flex items-center gap-1.5">
                                <span class="text-slate-500 font-normal">Invoice Grand Total:</span>
                                <span class="text-indigo-950 font-black text-sm">{{ form.currency_symbol || '$' }} 12,34.56</span>
                                <span class="text-[10px] text-indigo-500 font-mono">({{ form.currency_code || 'USD' }})</span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Sales Invoice Prefix *</label>
                            <input
                                v-model="form.invoice_prefix"
                                type="text"
                                required
class="w-full text-sm font-mono px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Purchase Order Prefix *</label>
                            <input
                                v-model="form.po_prefix"
                                type="text"
                                required
class="w-full text-sm font-mono px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-indigo-500"
                            />
                        </div>
                    </div>
                </div>

                <!-- Tab 4: Pre-Printed Letterheads & Margins -->
                <div v-show="activeTab === 'letterhead'" class="space-y-8">
                    <!-- 1. Invoice Design Template Selector -->
                    <div class="space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 border-b border-slate-100 pb-2">
                            <div>
                                <h2 class="text-base font-bold text-slate-900">1. Invoice Design Template</h2>
                                <p class="text-xs text-slate-500">Choose your preferred invoice style provided by the platform. You can preview each design with sample data.</p>
                            </div>
                            <span v-if="availableTemplates && availableTemplates.length" class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 self-start sm:self-auto">
                                Selected: {{ availableTemplates.find(t => t.key === form.invoice_template)?.name || 'Classic Modern' }}
                            </span>
                        </div>

                        <div v-if="availableTemplates && availableTemplates.length" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div
                                v-for="tpl in availableTemplates"
                                :key="tpl.id"
                                @click="form.invoice_template = tpl.key"
                                class="p-4 rounded-xl border-2 transition cursor-pointer flex flex-col justify-between"
                                :class="form.invoice_template === tpl.key 
                                    ? 'border-indigo-600 bg-indigo-50/40 ring-1 ring-indigo-500/30' 
                                    : 'border-slate-200 bg-white hover:border-slate-300'"
                            >
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <input 
                                                type="radio" 
                                                :value="tpl.key" 
                                                v-model="form.invoice_template" 
                                                class="text-indigo-600 focus:ring-indigo-500 w-4 h-4 cursor-pointer"
                                            />
                                            <span class="text-sm font-extrabold text-slate-900">{{ tpl.name }}</span>
                                        </div>
                                        <span v-if="tpl.is_default" class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">
                                            Default
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 leading-relaxed">{{ tpl.description }}</p>
                                </div>

                                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                                    <span class="text-[10px] font-mono text-slate-400 font-medium">{{ tpl.key }}</span>
                                    <button
                                        type="button"
                                        @click.stop="previewInvoiceBg(tpl.key)"
                                        class="text-xs font-bold text-indigo-600 hover:text-indigo-800 underline flex items-center gap-1 cursor-pointer"
                                    >
                                        Live Preview &rarr;
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Pre-Printed Letterhead Backgrounds -->
                    <div class="space-y-4">
                        <div class="border-b border-slate-100 pb-2">
                            <h2 class="text-base font-bold text-slate-900 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                                <span>2. Official Pad &amp; Letterhead Backgrounds</span>
                                <span class="text-xs font-normal text-slate-500">Standard A4 Dimensions (210mm × 297mm)</span>
                            </h2>
                            <p class="text-xs text-slate-500 mt-1">Upload your official letterhead pad image to render all customer invoices layered on top of your printed pad.</p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-100 text-xs text-blue-900 flex items-start gap-2.5">
                            <svg class="w-5 h-5 text-blue-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <div class="space-y-1">
                                <p class="font-bold">How Official Letterhead Pad Backgrounds Work:</p>
                                <p class="text-blue-800 leading-relaxed">
                                    Upload an A4 graphic background (PNG or JPG) that contains your official company header artwork and footer. Use the <strong>Top Margin</strong> control to align the invoice table cleanly below your artwork, and tick <em>Hide digital header</em> if your pad already contains your company name and address.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Two-Column Cards: Invoice Letterhead & Report Letterhead -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        
                        <!-- 1. Invoice & Sales Letterhead -->
                        <div class="p-4 sm:p-5 rounded-2xl bg-slate-50/80 border border-slate-200/90 space-y-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        Invoice & Sales Letterhead
                                    </h3>
                                    <p class="text-[11px] text-slate-500">Applied to Sales Invoices, Challans, and Quotes</p>
                                </div>
                                <span 
                                    v-if="settings.invoice_bg_path" 
                                    class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800"
                                >
                                    ● Active
                                </span>
                                <span 
                                    v-else 
                                    class="inline-flex items-center gap-1 text-[10px] font-medium px-2 py-0.5 rounded-full bg-slate-200 text-slate-600"
                                >
                                    Digital Mode
                                </span>
                            </div>

                            <!-- Current / Pending Image Preview -->
                            <div class="relative rounded-xl border border-dashed border-slate-300 bg-white p-3 text-center overflow-hidden">
                                <div v-if="invoiceBgPreview || settings.invoice_bg_url" class="relative group">
                                    <img 
                                        :src="invoiceBgPreview || settings.invoice_bg_url" 
                                        alt="Invoice Background Preview" 
                                        class="h-44 w-auto mx-auto object-contain rounded shadow-sm border border-slate-200 bg-white"
                                    />
                                    <div class="absolute inset-0 bg-slate-900/60 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 rounded">
                                        <button 
                                            type="button" 
                                            @click="previewInvoiceBg"
                                            class="px-3 py-1.5 rounded-lg bg-white/95 text-slate-800 text-xs font-bold hover:bg-white flex items-center gap-1 shadow"
                                        >
                                            <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                            Preview PDF
                                        </button>
                                        <button 
                                            v-if="settings.invoice_bg_path"
                                            type="button" 
                                            @click="removeInvoiceBg"
                                            class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold hover:bg-rose-700 flex items-center gap-1 shadow"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                            Remove
                                        </button>
                                    </div>
                                </div>
                                <div v-else class="py-6 flex flex-col items-center">
                                    <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <span class="text-xs text-slate-500 font-medium">No invoice background uploaded</span>
                                    <span class="text-[10px] text-slate-400">Default digital header will be used</span>
                                </div>
                            </div>

                            <!-- Upload Button & File Input -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Upload New Invoice Letterhead</label>
                                <input 
                                    ref="invoiceBgInput"
                                    type="file" 
                                    accept="image/png, image/jpeg, image/jpg"
                                    @change="handleInvoiceBgChange"
                                    class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer"
                                />
                                <span class="text-[10px] text-slate-400 block mt-1">Recommended: A4 portrait (2480 × 3508 px at 300 DPI), Max 5MB (.jpg, .png)</span>
                            </div>

                            <!-- Margin Offsets -->
                            <div class="pt-3 border-t border-slate-200/80 space-y-3">
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Printable Area Margins (mm)</span>
                                
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600 mb-1 flex items-center justify-between">
                                            <span>Top Margin (Header Offset)</span>
                                            <span class="text-indigo-600 font-mono font-bold">{{ form.invoice_margin_top }}mm</span>
                                        </label>
                                        <input 
                                            v-model.number="form.invoice_margin_top"
                                            type="range" 
                                            min="0" 
                                            max="120" 
                                            step="1"
                                            class="w-full accent-indigo-600 h-1.5 bg-slate-200 rounded-lg cursor-pointer"
                                        />
                                        <p class="text-[10px] text-slate-400 mt-0.5">Leaves room for your top logo/header</p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600 mb-1 flex items-center justify-between">
                                            <span>Bottom Margin (Footer Offset)</span>
                                            <span class="text-indigo-600 font-mono font-bold">{{ form.invoice_margin_bottom }}mm</span>
                                        </label>
                                        <input 
                                            v-model.number="form.invoice_margin_bottom"
                                            type="range" 
                                            min="0" 
                                            max="80" 
                                            step="1"
                                            class="w-full accent-indigo-600 h-1.5 bg-slate-200 rounded-lg cursor-pointer"
                                        />
                                        <p class="text-[10px] text-slate-400 mt-0.5">Leaves room for your bottom footer</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Hide Digital Header Toggle -->
                            <div class="pt-2 border-t border-slate-200/80">
                                <label class="flex items-start gap-2.5 cursor-pointer">
                                    <input 
                                        v-model="form.hide_header_on_pad" 
                                        type="checkbox" 
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4 mt-0.5 cursor-pointer"
                                    />
                                    <div>
                                        <span class="text-xs font-semibold text-slate-800 block">Hide digital header &amp; footer on official pad</span>
                                        <span class="text-[10px] text-slate-500 block">Suppresses the digital company name and contact info so they don't print over your official pre-printed letterhead pad artwork.</span>
                                    </div>
                                </label>
                            </div>

                            <!-- Live Action Button -->
                            <div class="pt-2">
                                <button
                                    type="button"
                                    @click="previewInvoiceBg"
                                    class="w-full py-2 px-3 rounded-xl border border-indigo-200 bg-white hover:bg-indigo-50/70 text-indigo-700 text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-2xs"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    Preview Sample Invoice PDF
                                </button>
                            </div>
                        </div>

                        <!-- 2. Financial Report Letterhead -->
                        <div class="p-4 sm:p-5 rounded-2xl bg-slate-50/80 border border-slate-200/90 space-y-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                        </svg>
                                        Financial Report Letterhead
                                    </h3>
                                    <p class="text-[11px] text-slate-500">Applied to Trial Balance, P&L, Balance Sheet, and Ledgers</p>
                                </div>
                                <span 
                                    v-if="settings.report_bg_path" 
                                    class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800"
                                >
                                    ● Active
                                </span>
                                <span 
                                    v-else 
                                    class="inline-flex items-center gap-1 text-[10px] font-medium px-2 py-0.5 rounded-full bg-slate-200 text-slate-600"
                                >
                                    Digital Mode
                                </span>
                            </div>

                            <!-- Current / Pending Image Preview -->
                            <div class="relative rounded-xl border border-dashed border-slate-300 bg-white p-3 text-center overflow-hidden">
                                <div v-if="reportBgPreview || settings.report_bg_url" class="relative group">
                                    <img 
                                        :src="reportBgPreview || settings.report_bg_url" 
                                        alt="Report Background Preview" 
                                        class="h-44 w-auto mx-auto object-contain rounded shadow-sm border border-slate-200 bg-white"
                                    />
                                    <div class="absolute inset-0 bg-slate-900/60 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 rounded">
                                        <button 
                                            type="button" 
                                            @click="previewReportBg"
                                            class="px-3 py-1.5 rounded-lg bg-white/95 text-slate-800 text-xs font-bold hover:bg-white flex items-center gap-1 shadow"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                            Preview PDF
                                        </button>
                                        <button 
                                            v-if="settings.report_bg_path"
                                            type="button" 
                                            @click="removeReportBg"
                                            class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold hover:bg-rose-700 flex items-center gap-1 shadow"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                            Remove
                                        </button>
                                    </div>
                                </div>
                                <div v-else class="py-6 flex flex-col items-center">
                                    <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <span class="text-xs text-slate-500 font-medium">No report background uploaded</span>
                                    <span class="text-[10px] text-slate-400">Default digital header will be used</span>
                                </div>
                            </div>

                            <!-- Upload Button & File Input -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Upload New Report Letterhead</label>
                                <input 
                                    ref="reportBgInput"
                                    type="file" 
                                    accept="image/png, image/jpeg, image/jpg"
                                    @change="handleReportBgChange"
                                    class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer"
                                />
                                <span class="text-[10px] text-slate-400 block mt-1">Recommended: A4 portrait (2480 × 3508 px at 300 DPI), Max 5MB (.jpg, .png)</span>
                            </div>

                            <!-- Margin Offsets -->
                            <div class="pt-3 border-t border-slate-200/80 space-y-3">
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Printable Area Margins (mm)</span>
                                
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600 mb-1 flex items-center justify-between">
                                            <span>Top Margin (Header Offset)</span>
                                            <span class="text-emerald-600 font-mono font-bold">{{ form.report_margin_top }}mm</span>
                                        </label>
                                        <input 
                                            v-model.number="form.report_margin_top"
                                            type="range" 
                                            min="0" 
                                            max="120" 
                                            step="1"
                                            class="w-full accent-emerald-600 h-1.5 bg-slate-200 rounded-lg cursor-pointer"
                                        />
                                        <p class="text-[10px] text-slate-400 mt-0.5">Leaves room for your top logo/header</p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600 mb-1 flex items-center justify-between">
                                            <span>Bottom Margin (Footer Offset)</span>
                                            <span class="text-emerald-600 font-mono font-bold">{{ form.report_margin_bottom }}mm</span>
                                        </label>
                                        <input 
                                            v-model.number="form.report_margin_bottom"
                                            type="range" 
                                            min="0" 
                                            max="80" 
                                            step="1"
                                            class="w-full accent-emerald-600 h-1.5 bg-slate-200 rounded-lg cursor-pointer"
                                        />
                                        <p class="text-[10px] text-slate-400 mt-0.5">Leaves room for your bottom footer</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Live Action Button -->
                            <div class="pt-2">
                                <button
                                    type="button"
                                    @click="previewReportBg"
                                    class="w-full py-2 px-3 rounded-xl border border-emerald-200 bg-white hover:bg-emerald-50/70 text-emerald-700 text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-2xs"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    Preview Sample Report PDF
                                </button>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Submit Action Footer -->
                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-slate-100">
                    <p class="text-xs text-slate-400 text-center sm:text-left">
                        Changes are saved to your current tenant workspace instantly.
                    </p>
                </div>

                <!-- Tab 5: Maintenance Mode -->
                <div v-show="activeTab === 'maintenance'" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Maintenance Mode</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Temporarily restrict staff access during updates or backups. Owner &amp; Admin still have full access.</p>
                    </div>
                    <label class="flex items-center gap-2.5 cursor-pointer pt-2">
                        <input type="checkbox" v-model="form.maintenance_mode" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Enable Maintenance Mode</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Maintenance Title</label>
                            <input v-model="form.maintenance_title" type="text" maxlength="120" class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Maintenance Message</label>
                            <input v-model="form.maintenance_message" type="text" maxlength="500" class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                        </div>
                    </div>
                </div>

                <!-- Tab 6: SMS Gateway -->
                <div v-show="activeTab === 'sms'" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">SMS Gateway (BulkSMSBD)</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Configure your BulkSMSBD API credentials for SMS notifications and OTPs.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">SMS Driver</label>
                            <select v-model="form.sms_driver" class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl">
                                <option value="bulksmsbd">BulkSMSBD (Live)</option>
                                <option value="log">Log (Local Testing)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Sender ID</label>
                            <input v-model="form.bulksmsbd_sender_id" type="text" maxlength="100" placeholder="88096176..." class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">API Key</label>
                            <input v-model="form.bulksmsbd_api_key" type="password" maxlength="255" placeholder="••••••••" class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">API Endpoint</label>
                            <input v-model="form.bulksmsbd_endpoint" type="url" maxlength="255" class="w-full text-sm px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                        </div>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full sm:w-auto px-6 py-2.5 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 shadow-md shadow-emerald-500/20 transition-all hover:scale-[1.01] active:scale-[0.99] disabled:opacity-50 text-center cursor-pointer"
                    >
                        Save Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- Remove Letterhead Confirmation Modal -->
        <ConfirmationModal
            :show="!!removingLetterhead"
            :title="removingLetterhead === 'invoice' ? 'Remove Invoice Letterhead' : 'Remove Report Letterhead'"
            variant="warning"
            icon="warning"
            :item-name="removingLetterhead === 'invoice' ? 'Custom Invoice Letterhead' : 'Custom Report Letterhead'"
            :message="`Are you sure you want to remove the custom ${removingLetterhead || ''} letterhead? Generated PDFs will automatically revert to standard digital branding.`"
            confirm-text="Remove Letterhead"
            :processing="isRemovingLetterhead"
            @confirm="executeRemoveLetterhead"
            @close="removingLetterhead = null"
        />
    </AppLayout>
</template>
