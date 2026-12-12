<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    transfers: Object,
    myOutletId: Number,
    isCentralAdmin: Boolean,
    filters: Object,
});

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');

const STATUS_LABELS = {
    pending_approval: 'Pending Approval',
    approved: 'Approved',
    rejected: 'Rejected',
    in_transit: 'In Transit',
    partially_received: 'Partially Received',
    received: 'Received',
    cancelled: 'Cancelled',
};
const STATUS_BADGES = {
    pending_approval: 'bg-amber-100 text-amber-800',
    approved: 'bg-sky-100 text-sky-700',
    rejected: 'bg-rose-100 text-rose-700',
    in_transit: 'bg-violet-100 text-violet-700',
    partially_received: 'bg-orange-100 text-orange-800',
    received: 'bg-emerald-100 text-emerald-700',
    cancelled: 'bg-slate-200 text-slate-500',
};
const REASON_LABELS = { remote_sale: 'Remote Sale', replenish: 'Replenish', manual: 'Manual' };

function applyFilter() {
    const params = {};
    if (search.value) params.search = search.value;
    if (status.value) params.status = status.value;
    router.get(route('stock-transfers.index'), params, { preserveState: true, replace: true });
}
function resetFilter() {
    search.value = ''; status.value = '';
    router.get(route('stock-transfers.index'), {}, { preserveState: false, replace: true });
}
</script>

<template>
    <Head title="Stock Transfers" />
    <AppLayout>
        <div class="space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-base font-extrabold text-slate-900">Inter-Outlet Stock Transfers</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Request stock from another outlet → source approves & dispatches → you receive.</p>
                </div>
                <Link :href="route('stock-transfers.create')" class="px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 shadow-sm">+ New Transfer Request</Link>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-3 flex flex-wrap gap-2 items-center">
                <input type="text" v-model="search" @keyup.enter="applyFilter" placeholder="Search transfer # / sale #" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs w-56 focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                <select v-model="status" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Statuses</option>
                    <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
                </select>
                <button @click="applyFilter" class="px-3 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700">Filter</button>
                <button @click="resetFilter" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Reset</button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-xs min-w-[900px]">
                    <thead>
                        <tr class="text-left text-slate-500 border-b border-slate-100">
                            <th class="px-4 py-3 font-semibold">Transfer</th>
                            <th class="px-4 py-3 font-semibold">Route</th>
                            <th class="px-4 py-3 font-semibold">Reason</th>
                            <th class="px-4 py-3 font-semibold">Linked Sale</th>
                            <th class="px-4 py-3 font-semibold">Items</th>
                            <th class="px-4 py-3 font-semibold">Requested By</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in transfers.data" :key="t.id" class="border-b border-slate-50 hover:bg-slate-50/60">
                            <td class="px-4 py-3 font-bold text-slate-800">{{ t.transfer_number }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ t.from_outlet?.name }} → {{ t.to_outlet?.name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ REASON_LABELS[t.reason_code] || 'Manual' }}</td>
                            <td class="px-4 py-3">
                                <Link v-if="t.sales_order" :href="route('remote-sales.show', t.sales_order.id)" class="font-bold text-indigo-600 hover:underline">{{ t.sales_order.order_number }}</Link>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ t.items?.length || 0 }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ t.requester?.name || '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full font-bold" :class="STATUS_BADGES[t.status] || 'bg-slate-100 text-slate-600'">{{ STATUS_LABELS[t.status] || t.status }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <Link :href="route('stock-transfers.show', t.id)" class="px-2.5 py-1.5 bg-indigo-50 text-indigo-700 font-bold rounded-lg hover:bg-indigo-100">Open</Link>
                            </td>
                        </tr>
                        <tr v-if="!transfers.data.length">
                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">No transfers found.</td>
                        </tr>
                    </tbody>
                </table>
                <div class="px-4 py-3 border-t border-slate-100 flex justify-between text-xs text-slate-500">
                    <span>Showing {{ transfers.data.length }} of {{ transfers.total }}</span>
                    <span>
                        <Link v-if="transfers.prev_page_url" :href="transfers.prev_page_url" class="px-2 py-1 font-bold text-indigo-600">← Prev</Link>
                        <Link v-if="transfers.next_page_url" :href="transfers.next_page_url" class="px-2 py-1 font-bold text-indigo-600">Next →</Link>
                    </span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
