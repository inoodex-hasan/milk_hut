<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    transfer: Object,
    can: Object,
});

const page = usePage();

const STATUS_LABELS = {
    pending_approval: 'Pending Approval',
    approved: 'Approved — Awaiting Dispatch',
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
const REASON_LABELS = { remote_sale: 'Remote Sale Fulfilment', replenish: 'Replenish', manual: 'Manual' };

const approveForm = useForm({});
const rejectForm = useForm({ reject_reason: '' });
const cancelForm = useForm({});

const dispatchForm = useForm({
    items: props.transfer.items.map(i => ({ id: i.id, dispatched_qty: i.requested_qty })),
});
const receiveForm = useForm({
    items: props.transfer.items.map(i => ({
        id: i.id,
        received_qty: Math.max(0, Number(i.dispatched_qty) - Number(i.received_qty)),
    })),
});

const timeline = computed(() => {
    const t = props.transfer;
    const steps = [{ label: `Requested by ${t.requester?.name || '—'}`, at: t.created_at }];
    if (t.approved_at) steps.push({ label: `Approved by ${t.approver?.name || 'source outlet'}`, at: t.approved_at });
    if (t.rejected_at) steps.push({ label: `Rejected: ${t.reject_reason || ''}`, at: t.rejected_at });
    if (t.dispatched_at) steps.push({ label: `Dispatched from ${t.from_outlet?.name || ''}`, at: t.dispatched_at });
    if (t.received_at) steps.push({ label: `Received at ${t.to_outlet?.name || ''}`, at: t.received_at });
    return steps;
});
</script>

<template>
    <Head :title="`Transfer ${transfer.transfer_number}`" />
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-base font-extrabold text-slate-900">{{ transfer.transfer_number }}</h1>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="STATUS_BADGES[transfer.status] || 'bg-slate-100 text-slate-600'">{{ STATUS_LABELS[transfer.status] || transfer.status }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">{{ REASON_LABELS[transfer.reason_code] || 'Manual' }}</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">{{ transfer.from_outlet?.name }} → {{ transfer.to_outlet?.name }}</p>
                </div>
                <div class="flex gap-2">
                    <Link v-if="transfer.sales_order" :href="route('remote-sales.show', transfer.sales_order.id)" class="px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 rounded-xl hover:bg-indigo-100 border border-indigo-200">Sale {{ transfer.sales_order.order_number }}</Link>
                    <Link :href="route('stock-transfers.index')" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Back to Transfers</Link>
                </div>
            </div>

            <div v-if="page.props.flash?.success" class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-xl px-4 py-3">{{ page.props.flash.success }}</div>
            <div v-if="Object.keys(page.props.errors || {}).length" class="bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold rounded-xl px-4 py-3">
                {{ Object.values(page.props.errors)[0] }}
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div class="lg:col-span-2 space-y-5">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Items</h2>
                        <table class="w-full text-xs">
                            <thead>
                                <tr class="text-left text-slate-500 border-b border-slate-100">
                                    <th class="py-2 font-semibold">Product</th>
                                    <th class="py-2 font-semibold text-right">Requested</th>
                                    <th class="py-2 font-semibold text-right">Dispatched</th>
                                    <th class="py-2 font-semibold text-right">Received</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="it in transfer.items" :key="it.id" class="border-b border-slate-50">
                                    <td class="py-2 font-semibold text-slate-800">{{ it.product?.name || ('#' + it.product_id) }}</td>
                                    <td class="py-2 text-right">{{ it.requested_qty }}</td>
                                    <td class="py-2 text-right">{{ it.dispatched_qty }}</td>
                                    <td class="py-2 text-right font-bold text-emerald-700">{{ it.received_qty }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-if="transfer.notes" class="text-xs text-slate-600 mt-3"><span class="font-semibold text-slate-500">Notes:</span> {{ transfer.notes }}</p>
                        <p v-if="transfer.reject_reason" class="text-xs text-rose-700 font-semibold mt-2">Rejection: {{ transfer.reject_reason }}</p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Timeline</h2>
                        <ol class="space-y-2">
                            <li v-for="(s, i) in timeline" :key="i" class="flex gap-2 text-xs">
                                <span class="mt-0.5 w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                <span><strong class="text-slate-800">{{ s.label }}</strong> <span class="text-slate-400">· {{ s.at ? new Date(s.at).toLocaleString() : '' }}</span></span>
                            </li>
                        </ol>
                    </div>
                </div>

                <div class="space-y-5">
                    <!-- Approve / Reject (source) -->
                    <div v-if="can.approve || can.reject" class="bg-white rounded-2xl border border-amber-200 p-5 space-y-3">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-amber-700">Source Outlet Decision</h2>
                        <p class="text-xs text-slate-600">Destination <strong>{{ transfer.to_outlet?.name }}</strong> is requesting these items from your outlet.</p>
                        <form v-if="can.approve" @submit.prevent="approveForm.post(route('stock-transfers.approve', transfer.id))">
                            <button type="submit" :disabled="approveForm.processing" class="w-full px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 disabled:opacity-50">Approve Transfer</button>
                        </form>
                        <form v-if="can.reject" @submit.prevent="rejectForm.post(route('stock-transfers.reject', transfer.id))" class="space-y-2">
                            <input type="text" v-model="rejectForm.reject_reason" placeholder="Rejection reason (required)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-rose-400 focus:ring-1 focus:ring-rose-400" />
                            <button type="submit" :disabled="rejectForm.processing" class="w-full px-4 py-2 bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold rounded-xl hover:bg-rose-100 disabled:opacity-50">Reject Transfer</button>
                        </form>
                    </div>

                    <!-- Dispatch (source) -->
                    <div v-if="can.dispatch" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Dispatch Goods</h2>
                        <p class="text-xs text-slate-600">Stock leaves <strong>{{ transfer.from_outlet?.name }}</strong> now. Adjust quantities if sending partial.</p>
                        <form @submit.prevent="dispatchForm.post(route('stock-transfers.dispatch', transfer.id))" class="space-y-2">
                            <div v-for="(row, idx) in dispatchForm.items" :key="row.id" class="flex items-center justify-between gap-2">
                                <span class="text-xs text-slate-700 truncate">{{ transfer.items[idx]?.product?.name }} <span class="text-slate-400">(req {{ transfer.items[idx]?.requested_qty }})</span></span>
                                <input type="number" min="0.01" step="any" v-model="row.dispatched_qty" class="w-24 px-2 py-1.5 bg-slate-50/70 border border-slate-200 rounded-lg text-xs text-right focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            </div>
                            <button type="submit" :disabled="dispatchForm.processing" class="w-full px-4 py-2 bg-violet-600 text-white text-xs font-bold rounded-xl hover:bg-violet-700 disabled:opacity-50">Confirm Dispatch</button>
                        </form>
                    </div>

                    <!-- Receive (destination) -->
                    <div v-if="can.receive" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Receive Goods</h2>
                        <p class="text-xs text-slate-600">Enter quantities actually received at <strong>{{ transfer.to_outlet?.name }}</strong>. Partial receipt is allowed.</p>
                        <form @submit.prevent="receiveForm.post(route('stock-transfers.receive', transfer.id))" class="space-y-2">
                            <div v-for="(row, idx) in receiveForm.items" :key="row.id" class="flex items-center justify-between gap-2">
                                <span class="text-xs text-slate-700 truncate">{{ transfer.items[idx]?.product?.name }} <span class="text-slate-400">(dispatched {{ transfer.items[idx]?.dispatched_qty }}, received {{ transfer.items[idx]?.received_qty }})</span></span>
                                <input type="number" min="0" step="any" v-model="row.received_qty" class="w-24 px-2 py-1.5 bg-slate-50/70 border border-slate-200 rounded-lg text-xs text-right focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            </div>
                            <button type="submit" :disabled="receiveForm.processing" class="w-full px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 disabled:opacity-50">Confirm Receipt</button>
                        </form>
                    </div>

                    <!-- Cancel -->
                    <div v-if="can.cancel" class="bg-white rounded-2xl border border-slate-200 p-5">
                        <form @submit.prevent="cancelForm.post(route('stock-transfers.cancel', transfer.id), { onBefore: () => confirm('Cancel this transfer request?') })">
                            <button type="submit" :disabled="cancelForm.processing" class="w-full px-4 py-2 bg-white text-rose-700 border border-rose-200 text-xs font-bold rounded-xl hover:bg-rose-50 disabled:opacity-50">Cancel Transfer</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
