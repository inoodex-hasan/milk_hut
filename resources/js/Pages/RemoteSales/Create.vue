<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    customers: Array,
    warehouses: Array,
    products: Array,
    financialAccounts: Array,
    defaultWarehouseId: Number,
    todayDate: String,
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');
const fmt = (n) => `${currencySymbol.value}${Number(n || 0).toFixed(2)}`;

const defaultAccount = (props.financialAccounts || []).find(a => a.is_default) || props.financialAccounts?.[0];

const form = useForm({
    order_source: 'call',
    customer_mode: 'existing',
    customer_id: '',
    new_customer_name: '',
    new_customer_phone: '',
    new_customer_email: '',
    delivery_address: '',
    delivery_area: '',
    latitude: '',
    longitude: '',
    warehouse_id: props.defaultWarehouseId || '',
    suggested_warehouse_id: '',
    outlet_override_reason: '',
    order_date: props.todayDate || new Date().toISOString().slice(0, 10),
    notes: '',
    discount_amount: 0,
    tax_amount: 0,
    delivery_fee: 0,
    paid_amount: 0,
    advance_financial_account_id: defaultAccount?.id || '',
    advance_payment_reference: '',
    items: [{ product_id: '', quantity: 1, unit_price: 0, warranty_days: 0 }],
});

const suggestions = ref([]);
const isSuggesting = ref(false);
let suggestTimer = null;

function stockAt(product, warehouseId) {
    if (!product || !warehouseId) return null;
    const lvl = (product.stock_levels || []).find(s => s.warehouse_id === warehouseId);
    return lvl ? lvl.available : 0;
}

function onCustomerChange() {
    const c = (props.customers || []).find(x => x.id === form.customer_id);
    if (!c) return;
    form.delivery_address = c.delivery_address || c.address || '';
    form.delivery_area = c.delivery_area || '';
    form.latitude = c.latitude ?? '';
    form.longitude = c.longitude ?? '';
}

async function fetchSuggestions() {
    isSuggesting.value = true;
    try {
        const params = {};
        if (form.latitude !== '' && form.latitude !== null) params.latitude = form.latitude;
        if (form.longitude !== '' && form.longitude !== null) params.longitude = form.longitude;
        params.items = form.items.filter(i => i.product_id).map(i => ({ product_id: i.product_id, quantity: i.quantity }));
        const res = await axios.get(route('remote-sales.suggest'), { params });
        suggestions.value = res.data.suggestions || [];
    } catch (e) {
        suggestions.value = [];
    } finally {
        isSuggesting.value = false;
    }
}

watch([() => form.latitude, () => form.longitude, () => form.items.map(i => `${i.product_id}:${i.quantity}`).join(',')], () => {
    clearTimeout(suggestTimer);
    suggestTimer = setTimeout(fetchSuggestions, 400);
}, { immediate: true });

function pickSuggestion(s) {
    form.warehouse_id = s.warehouse_id;
    form.suggested_warehouse_id = s.warehouse_id;
    form.outlet_override_reason = '';
}

function addItem() {
    form.items.push({ product_id: '', quantity: 1, unit_price: 0, warranty_days: 0 });
}
function removeItem(idx) {
    if (form.items.length > 1) form.items.splice(idx, 1);
}
function onProductChange(item) {
    const p = (props.products || []).find(x => x.id === item.product_id);
    if (p) {
        item.unit_price = p.unit_price;
        item.warranty_days = p.warranty_days || 0;
    }
}

const subtotal = computed(() => form.items.reduce((s, i) => s + (Number(i.quantity) || 0) * (Number(i.unit_price) || 0), 0));
const grandTotal = computed(() => Math.max(0, subtotal.value + (Number(form.tax_amount) || 0) + (Number(form.delivery_fee) || 0) - (Number(form.discount_amount) || 0)));
const codDue = computed(() => Math.max(0, grandTotal.value - (Number(form.paid_amount) || 0)));

function submit() {
    form.post(route('remote-sales.store'));
}
</script>

<template>
    <Head title="New Remote Sale" />
    <AppLayout>
        <div class="space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-base font-extrabold text-slate-900">New Remote Sale</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Phone / WhatsApp / Messenger order — stock will be reserved only when the outlet accepts.</p>
                </div>
                <Link :href="route('remote-sales.index')" class="px-4 py-2 bg-white border border-slate-300 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-50 shadow-sm">&larr; Back to Remote Sales</Link>
            </div>

            <form @submit.prevent="submit" class="space-y-5">
                <!-- Source + customer -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Order & Customer</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Order Source *</label>
                            <select v-model="form.order_source" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="call">Phone Call</option>
                                <option value="whatsapp">WhatsApp</option>
                                <option value="messenger">Messenger</option>
                                <option value="facebook">Facebook</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Order Date *</label>
                            <input type="date" v-model="form.order_date" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Customer Mode *</label>
                            <select v-model="form.customer_mode" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="existing">Existing Customer</option>
                                <option value="new">New Customer</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="form.order_source === 'other'">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Other Source Note</label>
                        <input type="text" v-model="form.notes" placeholder="Specify the order source or channel details..." class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        <p v-if="form.errors.notes" class="text-[11px] text-rose-600 mt-1">{{ form.errors.notes }}</p>
                    </div>

                    <div v-if="form.customer_mode === 'existing'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Customer *</label>
                            <select v-model="form.customer_id" @change="onCustomerChange" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select customer</option>
                                <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }} — {{ c.phone }}</option>
                            </select>
                            <p v-if="form.errors.customer_id" class="text-[11px] text-rose-600 mt-1">{{ form.errors.customer_id }}</p>
                        </div>
                    </div>

                    <div v-else class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Customer Name *</label>
                            <input type="text" v-model="form.new_customer_name" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            <p v-if="form.errors.new_customer_name" class="text-[11px] text-rose-600 mt-1">{{ form.errors.new_customer_name }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Phone *</label>
                            <input type="text" v-model="form.new_customer_phone" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            <p v-if="form.errors.new_customer_phone" class="text-[11px] text-rose-600 mt-1">{{ form.errors.new_customer_phone }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                            <input type="email" v-model="form.new_customer_email" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                    </div>
                </div>

                <!-- Delivery location + outlet suggestion -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Delivery Location & Outlet</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Delivery Address *</label>
                            <textarea v-model="form.delivery_address" rows="2" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"></textarea>
                            <p v-if="form.errors.delivery_address" class="text-[11px] text-rose-600 mt-1">{{ form.errors.delivery_address }}</p>
                        </div>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Area / Zone</label>
                                <input type="text" v-model="form.delivery_area" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Latitude (GPS)</label>
                                    <input type="number" step="any" v-model="form.latitude" placeholder="e.g. 23.8103" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Longitude (GPS)</label>
                                    <input type="number" step="any" v-model="form.longitude" placeholder="e.g. 90.4125" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="isSuggesting" class="text-xs text-slate-400">Finding nearest outlets…</div>
                    <div v-else-if="suggestions.length" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <button v-for="s in suggestions" :key="s.warehouse_id" type="button" @click="pickSuggestion(s)"
                            class="text-left p-3 rounded-xl border transition-all"
                            :class="form.warehouse_id === s.warehouse_id ? 'border-indigo-500 bg-indigo-50/60 ring-1 ring-indigo-500' : 'border-slate-200 bg-slate-50/50 hover:border-indigo-300'">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-800">{{ s.name }}</span>
                                <span v-if="s.distance_km !== null" class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700">{{ s.distance_km }} km</span>
                            </div>
                            <div class="text-[11px] mt-1" :class="s.stock_ok ? 'text-emerald-600 font-semibold' : 'text-rose-600 font-semibold'">
                                {{ s.stock_ok ? 'Full stock available' : 'Short stock (' + s.short_items.length + ' item' + (s.short_items.length > 1 ? 's' : '') + ')' }}
                            </div>
                            <div v-if="s.within_radius === false" class="text-[11px] text-amber-600 font-semibold mt-0.5">Outside delivery radius</div>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Fulfilling Outlet *</label>
                            <select v-model="form.warehouse_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select outlet (manual choice allowed)</option>
                                <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                            </select>
                            <p v-if="form.errors.warehouse_id" class="text-[11px] text-rose-600 mt-1">{{ form.errors.warehouse_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Override Reason (if different from suggestion)</label>
                            <input type="text" v-model="form.outlet_override_reason" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                    </div>
                </div>

                <!-- Items -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Items</h2>
                        <button type="button" @click="addItem" class="px-3 py-1.5 text-xs font-semibold bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">Add Item</button>
                    </div>
                    <p v-if="form.errors.items" class="text-[11px] text-rose-600">{{ form.errors.items }}</p>
                    <div v-for="(item, idx) in form.items" :key="idx" class="grid grid-cols-12 gap-2 items-end">
                        <div class="col-span-5">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Product *</label>
                            <select v-model="item.product_id" @change="onProductChange(item)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select product</option>
                                <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }} ({{ p.sku }})</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Qty *</label>
                            <input type="number" min="0.01" step="any" v-model="item.quantity" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Unit Price *</label>
                            <input type="number" min="0" step="any" v-model="item.unit_price" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Stock at Outlet</label>
                            <div class="px-3 py-2 text-xs font-bold" :class="(stockAt(products.find(p => p.id === item.product_id), form.warehouse_id) ?? 0) >= item.quantity ? 'text-emerald-600' : 'text-rose-600'">
                                {{ stockAt(products.find(p => p.id === item.product_id), form.warehouse_id) ?? '—' }}
                            </div>
                        </div>
                        <div class="col-span-1">
                            <button type="button" @click="removeItem(idx)" class="w-full px-2 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-xl">✕</button>
                        </div>
                    </div>
                </div>

                <!-- Money -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Charges & Advance Payment</h2>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Delivery Fee</label>
                            <input type="number" min="0" step="any" v-model="form.delivery_fee" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tax Amount</label>
                            <input type="number" min="0" step="any" v-model="form.tax_amount" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Discount</label>
                            <input type="number" min="0" step="any" v-model="form.discount_amount" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Advance Paid Now</label>
                            <input type="number" min="0" step="any" v-model="form.paid_amount" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                    </div>
                    <div v-if="Number(form.paid_amount) > 0" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Advance Deposit Account *</label>
                            <select v-model="form.advance_financial_account_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select account</option>
                                <option v-for="a in financialAccounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.type }})</option>
                            </select>
                            <p v-if="form.errors.advance_financial_account_id" class="text-[11px] text-rose-600 mt-1">{{ form.errors.advance_financial_account_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Payment Reference</label>
                            <input type="text" v-model="form.advance_payment_reference" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-x-6 gap-y-1 text-xs text-slate-600">
                        <span>Subtotal: <strong>{{ fmt(subtotal) }}</strong></span>
                        <span>Grand Total: <strong>{{ fmt(grandTotal) }}</strong></span>
                        <span>COD on Delivery: <strong class="text-indigo-700">{{ fmt(codDue) }}</strong></span>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
                        <textarea v-model="form.notes" rows="2" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <Link :href="route('remote-sales.index')" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Cancel</Link>
                    <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 shadow-sm disabled:opacity-50">
                        {{ form.processing ? 'Creating…' : 'Create Remote Sale & Send to Outlet' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
