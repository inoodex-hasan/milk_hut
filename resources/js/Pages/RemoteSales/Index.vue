<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    orders: Object,
    warehouses: Array,
    metrics: Object,
    unassignedOutlets: { type: Array, default: () => [] },
    filters: Object,
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');
const fmt = (n) => `${currencySymbol.value}${Number(n || 0).toFixed(2)}`;

const search = ref(props.filters.search || '');
const fulfillmentStatus = ref(props.filters.fulfillment_status || '');
const warehouseId = ref(props.filters.warehouse_id || '');

const FULFILLMENT_LABELS = {
    pending_outlet: 'Pending Outlet',
    rejected: 'Rejected by Outlet',
    accepted: 'Accepted',
    rider_assigned: 'Rider Assigned',
    out_for_delivery: 'Out for Delivery',
    delivered: 'Delivered — Cash Pending',
    failed_delivery: 'Failed Delivery',
    cash_verified: 'Completed',
    cancelled: 'Cancelled',
};
const FULFILLMENT_BADGES = {
    pending_outlet: 'bg-amber-100 text-amber-800',
    rejected: 'bg-rose-100 text-rose-700',
    accepted: 'bg-sky-100 text-sky-700',
    rider_assigned: 'bg-indigo-100 text-indigo-700',
    out_for_delivery: 'bg-violet-100 text-violet-700',
    delivered: 'bg-orange-100 text-orange-800',
    failed_delivery: 'bg-rose-100 text-rose-700',
    cash_verified: 'bg-emerald-100 text-emerald-700',
    cancelled: 'bg-slate-200 text-slate-500',
};

function applyFilter() {
    const params = {};
    if (search.value) params.search = search.value;
    if (fulfillmentStatus.value) params.fulfillment_status = fulfillmentStatus.value;
    if (warehouseId.value) params.warehouse_id = warehouseId.value;
    router.get(route('remote-sales.index'), params, { preserveState: true, replace: true });
}
function resetFilter() {
    search.value = ''; fulfillmentStatus.value = ''; warehouseId.value = '';
    router.get(route('remote-sales.index'), {}, { preserveState: false, replace: true });
}
</script>

<template>
    <Head title="Remote Sales" />
    <AppLayout>
        <div class="space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-base font-extrabold text-slate-900">Remote Sales</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Phone / WhatsApp / Messenger orders fulfilled by outlets.</p>
                </div>
                <div class="flex gap-2">
                    <Link :href="route('cod-register.index')" class="px-4 py-2 bg-white border border-slate-300 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-50 shadow-sm">COD Register</Link>
                    <Link :href="route('remote-sales.create')" class="px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 shadow-sm">+ New Remote Sale</Link>
                </div>
            </div>

            <div v-if="metrics.overdue_pending > 0" class="bg-rose-50 border border-rose-200 rounded-2xl p-4">
                <p class="text-xs font-bold text-rose-800">{{ metrics.overdue_pending }} remote order(s) waiting more than 24 hours for outlet acceptance.</p>
                <p class="text-xs text-rose-700 mt-1">Chase the outlet manager or reassign the order from its detail page.</p>
            </div>

            <div v-if="unassignedOutlets.length" class="bg-amber-50 border border-amber-200 rounded-2xl p-4">
                <p class="text-xs font-bold text-amber-800">Outlet manager setup needed</p>
                <p class="text-xs text-amber-700 mt-1">
                    These outlets have no assigned manager yet (Settings → Team → assign outlet):
                    {{ unassignedOutlets.map(o => o.name).join(', ') }}.
                    Remote orders sent to them cannot be accepted until a manager is assigned.
                </p>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Pending Outlet</p>
                    <p class="text-lg font-extrabold text-amber-600 mt-1">{{ metrics.pending_outlet }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Rejected</p>
                    <p class="text-lg font-extrabold text-rose-600 mt-1">{{ metrics.rejected }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">In Fulfilment</p>
                    <p class="text-lg font-extrabold text-indigo-600 mt-1">{{ metrics.out_for_delivery }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Delivered · Cash Pending</p>
                    <p class="text-lg font-extrabold text-orange-600 mt-1">{{ metrics.delivered_awaiting_cash }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Completed</p>
                    <p class="text-lg font-extrabold text-emerald-600 mt-1">{{ metrics.completed }}</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-3 flex flex-wrap gap-2 items-center">
                <input type="text" v-model="search" @keyup.enter="applyFilter" placeholder="Search order / customer / phone" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs w-56 focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                <select v-model="fulfillmentStatus" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Stages</option>
                    <option v-for="(label, key) in FULFILLMENT_LABELS" :key="key" :value="key">{{ label }}</option>
                </select>
                <select v-model="warehouseId" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Outlets</option>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
                <button @click="applyFilter" class="px-3 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700">Filter</button>
                <button @click="resetFilter" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Reset</button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-xs min-w-[900px]">
                    <thead>
                        <tr class="text-left text-slate-500 border-b border-slate-100">
                            <th class="px-4 py-3 font-semibold">Order</th>
                            <th class="px-4 py-3 font-semibold">Customer</th>
                            <th class="px-4 py-3 font-semibold">Outlet</th>
                            <th class="px-4 py-3 font-semibold">Source</th>
                            <th class="px-4 py-3 font-semibold">Total</th>
                            <th class="px-4 py-3 font-semibold">Paid / Due</th>
                            <th class="px-4 py-3 font-semibold">Stage</th>
                            <th class="px-4 py-3 font-semibold">Payment</th>
                            <th class="px-4 py-3 font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in orders.data" :key="o.id" class="border-b border-slate-50 hover:bg-slate-50/60">
                            <td class="px-4 py-3 font-bold text-slate-800">{{ o.order_number }}</td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ o.customer?.name || '—' }}</div>
                                <div class="text-slate-400">{{ o.customer?.phone || '' }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ o.warehouse?.name || '—' }}</td>
                            <td class="px-4 py-3 capitalize text-slate-600">{{ o.order_source || '—' }}</td>
                            <td class="px-4 py-3 font-semibold">{{ fmt(o.total_amount) }}</td>
                            <td class="px-4 py-3">
                                <div>{{ fmt(o.paid_amount) }}</div>
                                <div class="text-rose-600 font-semibold" v-if="Number(o.due_amount) > 0">{{ fmt(o.due_amount) }} due</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full font-bold" :class="FULFILLMENT_BADGES[o.remote_delivery?.fulfillment_status] || 'bg-slate-100 text-slate-600'">
                                    {{ FULFILLMENT_LABELS[o.remote_delivery?.fulfillment_status] || o.status }}
                                </span>
                                <div v-if="o.acceptance_age_hours > 24" class="text-[11px] font-bold text-rose-600 mt-1">Waiting {{ o.acceptance_age_hours }}h</div>
                            </td>
                            <td class="px-4 py-3 capitalize text-slate-600">{{ (o.payment_status || '').replace('_', ' ') }}</td>
                            <td class="px-4 py-3">
                                <Link :href="route('remote-sales.show', o.id)" class="px-2.5 py-1.5 bg-indigo-50 text-indigo-700 font-bold rounded-lg hover:bg-indigo-100">Open</Link>
                            </td>
                        </tr>
                        <tr v-if="!orders.data.length">
                            <td colspan="9" class="px-4 py-10 text-center text-slate-400">No remote sales found.</td>
                        </tr>
                    </tbody>
                </table>
                <div class="px-4 py-3 border-t border-slate-100 flex justify-between text-xs text-slate-500">
                    <span>Showing {{ orders.data.length }} of {{ orders.total }}</span>
                    <span>
                        <Link v-if="orders.prev_page_url" :href="orders.prev_page_url" class="px-2 py-1 font-bold text-indigo-600">← Prev</Link>
                        <Link v-if="orders.next_page_url" :href="orders.next_page_url" class="px-2 py-1 font-bold text-indigo-600">Next →</Link>
                    </span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
