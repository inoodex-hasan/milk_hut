<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    orders: Object,
    myOutlet: Object,
    hasOutletAssignment: Boolean,
    filters: Object,
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');
const fmt = (n) => `${currencySymbol.value}${Number(n || 0).toFixed(2)}`;

const fulfillmentStatus = ref(props.filters.fulfillment_status || '');

const FULFILLMENT_LABELS = {
    pending_outlet: 'Pending Acceptance',
    rejected: 'Rejected',
    accepted: 'Accepted',
    rider_assigned: 'Rider Assigned',
    out_for_delivery: 'Out for Delivery',
    delivered: 'Delivered — Verify Cash',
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
    if (fulfillmentStatus.value) params.fulfillment_status = fulfillmentStatus.value;
    router.get(route('outlet-orders.index'), params, { preserveState: true, replace: true });
}
</script>

<template>
    <Head title="Outlet Orders" />
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-base font-extrabold text-slate-900">Outlet Orders</h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Remote sales assigned to <strong>{{ myOutlet?.name || 'your outlet' }}</strong> — accept, hand over to delivery staff, and verify COD cash.
                </p>
            </div>

            <div v-if="!hasOutletAssignment" class="bg-amber-50 border border-amber-200 rounded-2xl p-4">
                <p class="text-xs font-bold text-amber-800">No outlet assigned to your account</p>
                <p class="text-xs text-amber-700 mt-1">Ask the Central Admin (Owner) to assign your outlet under Settings → Team → your member row, then reload this page.</p>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-3 flex flex-wrap gap-2 items-center">
                <select v-model="fulfillmentStatus" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Stages</option>
                    <option v-for="(label, key) in FULFILLMENT_LABELS" :key="key" :value="key">{{ label }}</option>
                </select>
                <button @click="applyFilter" class="px-3 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700">Filter</button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-xs min-w-[860px]">
                    <thead>
                        <tr class="text-left text-slate-500 border-b border-slate-100">
                            <th class="px-4 py-3 font-semibold">Order</th>
                            <th class="px-4 py-3 font-semibold">Customer</th>
                            <th class="px-4 py-3 font-semibold">Delivery Area</th>
                            <th class="px-4 py-3 font-semibold">Total / COD Due</th>
                            <th class="px-4 py-3 font-semibold">Rider</th>
                            <th class="px-4 py-3 font-semibold">Stage</th>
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
                            <td class="px-4 py-3 text-slate-600">{{ o.remote_delivery?.delivery_area || '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="font-semibold">{{ fmt(o.total_amount) }}</div>
                                <div class="text-rose-600 font-semibold" v-if="Number(o.due_amount) > 0">{{ fmt(o.due_amount) }} COD due</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ o.remote_delivery?.delivery_employee_name || 'Not assigned' }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full font-bold" :class="FULFILLMENT_BADGES[o.remote_delivery?.fulfillment_status] || 'bg-slate-100 text-slate-600'">
                                    {{ FULFILLMENT_LABELS[o.remote_delivery?.fulfillment_status] || o.status }}
                                </span>
                                <div v-if="o.acceptance_age_hours > 24" class="text-[11px] font-bold text-rose-600 mt-1">Waiting {{ o.acceptance_age_hours }}h — please accept or reject</div>
                            </td>
                            <td class="px-4 py-3">
                                <Link :href="route('remote-sales.show', o.id)" class="px-2.5 py-1.5 bg-indigo-50 text-indigo-700 font-bold rounded-lg hover:bg-indigo-100">Open</Link>
                            </td>
                        </tr>
                        <tr v-if="!orders.data.length">
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">No remote orders for your outlet yet.</td>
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
