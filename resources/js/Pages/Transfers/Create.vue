<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    warehouses: Array,
    products: Array,
    myOutletId: Number,
    prefill: { type: Object, default: () => ({}) },
});

const form = useForm({
    from_warehouse_id: '',
    to_warehouse_id: props.prefill?.to_warehouse_id || props.myOutletId || '',
    sales_order_id: props.prefill?.sales_order_id || '',
    reason_code: props.prefill?.sales_order_id ? 'remote_sale' : 'manual',
    notes: '',
    items: [{ product_id: '', quantity: 1 }],
});

function stockAt(product, warehouseId) {
    if (!product || !warehouseId) return null;
    const lvl = (product.stock_levels || []).find(s => s.warehouse_id === warehouseId);
    return lvl ? lvl.available : 0;
}

function addItem() { form.items.push({ product_id: '', quantity: 1 }); }
function removeItem(idx) { if (form.items.length > 1) form.items.splice(idx, 1); }

const isLinkedSale = computed(() => Boolean(form.sales_order_id));

function submit() { form.post(route('stock-transfers.store')); }
</script>

<template>
    <Head title="New Stock Transfer" />
    <AppLayout>
        <div class="space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-base font-extrabold text-slate-900">New Transfer Request</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Sent to the source outlet for approval. Stock moves only when they dispatch.</p>
                </div>
                <Link :href="route('stock-transfers.index')" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Back to Transfers</Link>
            </div>

            <div v-if="isLinkedSale" class="bg-indigo-50 border border-indigo-200 rounded-2xl p-4">
                <p class="text-xs font-bold text-indigo-800">Linked to a remote sale</p>
                <p class="text-xs text-indigo-700 mt-1">Destination must match the sale's outlet. The sale waits until this transfer is received (or the Central Admin reassigns it).</p>
            </div>

            <form @submit.prevent="submit" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">From Outlet (Source) *</label>
                        <select v-model="form.from_warehouse_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                            <option value="">Select source outlet</option>
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                        </select>
                        <p v-if="form.errors.from_warehouse_id" class="text-[11px] text-rose-600 mt-1">{{ form.errors.from_warehouse_id }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">To Outlet (Destination) *</label>
                        <select v-model="form.to_warehouse_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                            <option value="">Select destination outlet</option>
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                        </select>
                        <p v-if="form.errors.to_warehouse_id" class="text-[11px] text-rose-600 mt-1">{{ form.errors.to_warehouse_id }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Reason</label>
                        <select v-model="form.reason_code" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                            <option value="manual">Manual Transfer</option>
                            <option value="replenish">Restock (Low Stock)</option>
                            <option value="remote_sale">Remote Sale Fulfilment</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
                    <textarea v-model="form.notes" rows="2" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"></textarea>
                </div>

                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Items</h2>
                    <button type="button" @click="addItem" class="px-3 py-1.5 text-xs font-semibold bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">Add Item</button>
                </div>
                <p v-if="form.errors.items" class="text-[11px] text-rose-600">{{ form.errors.items }}</p>

                <div v-for="(item, idx) in form.items" :key="idx" class="grid grid-cols-12 gap-2 items-end">
                    <div class="col-span-6">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Product *</label>
                        <select v-model="item.product_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                            <option value="">Select product</option>
                            <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }} ({{ p.sku }})</option>
                        </select>
                    </div>
                    <div class="col-span-3">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Quantity *</label>
                        <input type="number" min="0.01" step="any" v-model="item.quantity" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">At Source</label>
                        <div class="px-1 py-2 text-xs font-bold" :class="(stockAt(products.find(p => p.id === item.product_id), form.from_warehouse_id) ?? 0) >= item.quantity ? 'text-emerald-600' : 'text-rose-600'">
                            {{ stockAt(products.find(p => p.id === item.product_id), form.from_warehouse_id) ?? '—' }}
                        </div>
                    </div>
                    <div class="col-span-1">
                        <button type="button" @click="removeItem(idx)" class="w-full px-2 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-xl">✕</button>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <Link :href="route('stock-transfers.index')" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Cancel</Link>
                    <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 shadow-sm disabled:opacity-50">
                        {{ form.processing ? 'Sending…' : 'Send Transfer Request' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
