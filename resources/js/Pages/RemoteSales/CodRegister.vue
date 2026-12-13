<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    metrics: Object,
    perRider: Array,
    perOutlet: Array,
    recent: Array,
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');
const fmt = (n) => `${currencySymbol.value}${Number(n || 0).toFixed(2)}`;

const STATUS_LABELS = {
    pending_outlet: 'Pending Outlet',
    rejected: 'Rejected',
    accepted: 'Accepted',
    rider_assigned: 'Rider Assigned',
    out_for_delivery: 'Out for Delivery',
    delivered: 'Delivered — Cash Pending',
    failed_delivery: 'Failed Delivery',
    cash_verified: 'Completed',
    cancelled: 'Cancelled',
};
</script>

<template>
    <Head title="COD Register" />
    <AppLayout>
        <div class="space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-base font-extrabold text-slate-900">COD Register</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Cash-on-delivery expected vs collected vs verified — per rider and per outlet.</p>
                </div>
                <Link :href="route('remote-sales.index')" class="px-4 py-2 bg-white border border-slate-300 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-50 shadow-sm">&larr; Back to Remote Sales</Link>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Cash Held by Riders</p>
                    <p class="text-lg font-extrabold text-orange-600 mt-1">{{ fmt(metrics.held_by_riders) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Total Verified</p>
                    <p class="text-lg font-extrabold text-emerald-600 mt-1">{{ fmt(metrics.verified_total) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Total Discrepancy</p>
                    <p class="text-lg font-extrabold mt-1" :class="Number(metrics.discrepancy_total) !== 0 ? 'text-rose-600' : 'text-slate-800'">{{ fmt(metrics.discrepancy_total) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Overdue Pending (&gt;24h)</p>
                    <p class="text-lg font-extrabold mt-1" :class="metrics.overdue_pending > 0 ? 'text-rose-600' : 'text-slate-800'">{{ metrics.overdue_pending }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Total Deliveries</p>
                    <p class="text-lg font-extrabold text-slate-800 mt-1">{{ metrics.total_deliveries }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs text-slate-500 font-semibold">Cash Refunds Issued</p>
                    <p class="text-lg font-extrabold mt-1" :class="Number(metrics.refunds_total) > 0 ? 'text-rose-600' : 'text-slate-800'">{{ fmt(metrics.refunds_total) }}</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Per Delivery Staff</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs min-w-[820px]">
                        <thead>
                            <tr class="text-left text-slate-500 border-b border-slate-100">
                                <th class="py-2 pr-3 font-semibold">Staff</th>
                                <th class="py-2 px-3 font-semibold text-right">Deliveries</th>
                                <th class="py-2 px-3 font-semibold text-right">Expected</th>
                                <th class="py-2 px-3 font-semibold text-right">Collected</th>
                                <th class="py-2 px-3 font-semibold text-right">Verified</th>
                                <th class="py-2 px-3 font-semibold text-right">Discrepancy</th>
                                <th class="py-2 px-3 font-semibold text-right">Currently Holding</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in perRider" :key="r.employee_id" class="border-b border-slate-50">
                                <td class="py-2 pr-3">
                                    <div class="font-bold text-slate-800">{{ r.name }}</div>
                                    <div class="text-slate-400">{{ r.code }} · {{ r.designation }} · {{ r.phone }}</div>
                                </td>
                                <td class="py-2 px-3 text-right">{{ r.deliveries }}</td>
                                <td class="py-2 px-3 text-right">{{ fmt(r.expected) }}</td>
                                <td class="py-2 px-3 text-right">{{ fmt(r.collected) }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-emerald-700">{{ fmt(r.verified) }}</td>
                                <td class="py-2 px-3 text-right font-bold" :class="Number(r.discrepancy) !== 0 ? 'text-rose-600' : 'text-slate-500'">{{ fmt(r.discrepancy) }}</td>
                                <td class="py-2 px-3 text-right font-bold text-orange-700">{{ fmt(r.holding) }}</td>
                            </tr>
                            <tr v-if="!perRider.length"><td colspan="7" class="py-8 text-center text-slate-400">No rider deliveries recorded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Per Outlet</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs min-w-[820px]">
                        <thead>
                            <tr class="text-left text-slate-500 border-b border-slate-100">
                                <th class="py-2 pr-3 font-semibold">Outlet</th>
                                <th class="py-2 px-3 font-semibold text-right">Deliveries</th>
                                <th class="py-2 px-3 font-semibold text-right">Pending</th>
                                <th class="py-2 px-3 font-semibold text-right">In Fulfilment</th>
                                <th class="py-2 px-3 font-semibold text-right">Awaiting Cash</th>
                                <th class="py-2 px-3 font-semibold text-right">Completed</th>
                                <th class="py-2 px-3 font-semibold text-right">Verified</th>
                                <th class="py-2 px-3 font-semibold text-right">Discrepancy</th>
                                <th class="py-2 px-3 font-semibold text-right">Cash Refunds</th>
                                <th class="py-2 px-3 font-semibold text-right">Held by Riders</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in perOutlet" :key="o.outlet_id" class="border-b border-slate-50">
                                <td class="py-2 pr-3 font-bold text-slate-800">{{ o.outlet_name }}</td>
                                <td class="py-2 px-3 text-right">{{ o.deliveries }}</td>
                                <td class="py-2 px-3 text-right">{{ o.pending_outlet }}</td>
                                <td class="py-2 px-3 text-right">{{ o.out_for_delivery }}</td>
                                <td class="py-2 px-3 text-right">{{ o.delivered_awaiting_cash }}</td>
                                <td class="py-2 px-3 text-right">{{ o.completed }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-emerald-700">{{ fmt(o.verified) }}</td>
                                <td class="py-2 px-3 text-right font-bold" :class="Number(o.discrepancy) !== 0 ? 'text-rose-600' : 'text-slate-500'">{{ fmt(o.discrepancy) }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-rose-600">{{ fmt(o.refunds || 0) }}</td>
                                <td class="py-2 px-3 text-right font-bold text-orange-700">{{ fmt(o.holding) }}</td>
                            </tr>
                            <tr v-if="!perOutlet.length"><td colspan="9" class="py-8 text-center text-slate-400">No outlet deliveries recorded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Recent Deliveries</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs min-w-[900px]">
                        <thead>
                            <tr class="text-left text-slate-500 border-b border-slate-100">
                                <th class="py-2 pr-3 font-semibold">Order</th>
                                <th class="py-2 px-3 font-semibold">Outlet</th>
                                <th class="py-2 px-3 font-semibold">Rider</th>
                                <th class="py-2 px-3 font-semibold">Stage</th>
                                <th class="py-2 px-3 font-semibold text-right">Expected</th>
                                <th class="py-2 px-3 font-semibold text-right">Collected</th>
                                <th class="py-2 px-3 font-semibold text-right">Verified</th>
                                <th class="py-2 px-3 font-semibold text-right">Discrepancy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in recent" :key="d.id" class="border-b border-slate-50">
                                <td class="py-2 pr-3 font-bold text-slate-800">{{ d.order_number }}</td>
                                <td class="py-2 px-3 text-slate-600">{{ d.outlet || '—' }}</td>
                                <td class="py-2 px-3 text-slate-600">{{ d.rider || '—' }}</td>
                                <td class="py-2 px-3 text-slate-600">{{ STATUS_LABELS[d.status] || d.status }}</td>
                                <td class="py-2 px-3 text-right">{{ fmt(d.expected) }}</td>
                                <td class="py-2 px-3 text-right">{{ d.collected !== null ? fmt(d.collected) : '—' }}</td>
                                <td class="py-2 px-3 text-right font-semibold">{{ d.verified !== null ? fmt(d.verified) : '—' }}</td>
                                <td class="py-2 px-3 text-right font-bold" :class="Number(d.discrepancy) !== 0 ? 'text-rose-600' : 'text-slate-400'">{{ fmt(d.discrepancy) }}</td>
                            </tr>
                            <tr v-if="!recent.length"><td colspan="8" class="py-8 text-center text-slate-400">No deliveries recorded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
