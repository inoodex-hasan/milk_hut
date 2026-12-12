<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    order: Object,
    delivery: Object,
    isCentralAdmin: Boolean,
    myOutletId: Number,
    employees: Array,
    warehouses: Array,
    financialAccounts: Array,
    can: Object,
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');
const fmt = (n) => `${currencySymbol.value}${Number(n ?? 0).toFixed(2)}`;

const FULFILLMENT_LABELS = {
    pending_outlet: 'Pending Outlet Acceptance',
    rejected: 'Rejected by Outlet',
    accepted: 'Accepted — Stock Reserved',
    rider_assigned: 'Delivery Staff Assigned',
    out_for_delivery: 'Out for Delivery',
    delivered: 'Delivered — Verify COD Cash',
    failed_delivery: 'Failed Delivery',
    cash_verified: 'Completed — Cash Verified',
    cancelled: 'Cancelled',
};

const defaultAccount = (props.financialAccounts || []).find(a => a.is_default) || props.financialAccounts?.[0];

const acceptForm = useForm({});
const rejectForm = useForm({ reject_reason: '' });
const reassignForm = useForm({ warehouse_id: '', reason: '' });
const riderForm = useForm({ employee_id: '', vehicle_no: '', vehicle_type: '' });
const deliveredForm = useForm({ collected_amount: props.delivery?.expected_cod_amount ?? '', delivery_note: '' });
const verifyForm = useForm({
    verified_amount: props.delivery?.collected_amount ?? props.delivery?.expected_cod_amount ?? '',
    financial_account_id: defaultAccount?.id || '',
    discrepancy_note: '',
});
const cancelForm = useForm({});
const failForm = useForm({ failed_reason: '' });
const restockForm = useForm({});

function mapsUrl() {
    const d = props.delivery;
    if (d?.latitude && d?.longitude) return `https://www.google.com/maps/search/?api=1&query=${d.latitude},${d.longitude}`;
    const addr = d?.delivery_address || props.order.customer?.address || '';
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(addr)}`;
}

const timeline = computed(() => {
    const d = props.delivery || {};
    const o = props.order;
    const steps = [
        { label: 'Order created by Central Admin', at: o.created_at, done: true },
        { label: `Sent to outlet: ${o.warehouse?.name || ''}`, at: o.created_at, done: true },
    ];
    if (d.accepted_at) steps.push({ label: 'Outlet accepted — stock reserved', at: d.accepted_at, done: true });
    if (d.rejected_at) steps.push({ label: `Outlet rejected: ${d.reject_reason || ''}`, at: d.rejected_at, done: true });
    if (d.assigned_rider_at) steps.push({ label: `Delivery staff assigned: ${d.delivery_employee_name || ''}`, at: d.assigned_rider_at, done: true });
    if (d.handed_over_at) steps.push({ label: 'Goods handed over to delivery staff', at: d.handed_over_at, done: true });
    if (d.delivered_at) steps.push({ label: 'Delivered to customer', at: d.delivered_at, done: true });
    if (d.verified_at) steps.push({ label: 'COD cash verified at outlet', at: d.verified_at, done: true });
    return steps;
});
</script>

<template>
    <Head :title="`Remote Sale ${order.order_number}`" />
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-base font-extrabold text-slate-900">{{ order.order_number }}</h1>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700 uppercase">{{ FULFILLMENT_LABELS[delivery?.fulfillment_status] || order.status }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 capitalize">{{ (order.payment_status || '').replace('_', ' ') }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 capitalize">{{ order.order_source }}</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">
                        Outlet: <strong>{{ order.warehouse?.name }}</strong>
                        <span v-if="delivery?.suggested_outlet?.name"> · Suggested: {{ delivery.suggested_outlet.name }} ({{ delivery.suggestion_reason || 'system suggestion' }})</span>
                    </p>
                </div>
                <div class="flex gap-2">
                    <a :href="mapsUrl()" target="_blank" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl border border-slate-200 bg-white">Open in Maps</a>
                    <a :href="route('sales.invoice', order.id)" target="_blank" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl border border-slate-200 bg-white">Invoice PDF</a>
                    <a v-if="delivery?.delivery_challan_id" :href="route('challans.pdf', delivery.delivery_challan_id)" target="_blank" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl border border-slate-200 bg-white">Challan PDF</a>
                    <Link v-if="['pending_outlet', 'accepted', 'rider_assigned'].includes(delivery?.fulfillment_status)" :href="route('stock-transfers.create') + '?sales_order_id=' + order.id + '&to_warehouse_id=' + (delivery.assigned_outlet_id || order.warehouse_id)" class="px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-xl border border-indigo-200">Request Transfer</Link>
                    <a v-if="delivery?.verified_at" :href="route('sales.cod-handover-slip', order.id)" target="_blank" class="px-3 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-xl border border-emerald-200">COD Handover Slip</a>
                    <Link :href="isCentralAdmin ? route('remote-sales.index') : route('outlet-orders.index')" class="px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">Back</Link>
                </div>
            </div>

            <div v-if="page.props.flash?.success" class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-xl px-4 py-3">{{ page.props.flash.success }}</div>
            <div v-if="page.props.flash?.error || Object.keys(page.props.errors || {}).length" class="bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold rounded-xl px-4 py-3">
                {{ page.props.flash?.error || Object.values(page.props.errors)[0] }}
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div class="lg:col-span-2 space-y-5">
                    <!-- Items -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Items</h2>
                        <table class="w-full text-xs">
                            <thead>
                                <tr class="text-left text-slate-500 border-b border-slate-100">
                                    <th class="py-2 font-semibold">Product</th>
                                    <th class="py-2 font-semibold text-right">Qty</th>
                                    <th class="py-2 font-semibold text-right">Unit Price</th>
                                    <th class="py-2 font-semibold text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="it in order.items" :key="it.id" class="border-b border-slate-50">
                                    <td class="py-2 font-semibold text-slate-800">{{ it.product?.name || ('#' + it.product_id) }}</td>
                                    <td class="py-2 text-right">{{ it.quantity }}</td>
                                    <td class="py-2 text-right">{{ fmt(it.unit_price) }}</td>
                                    <td class="py-2 text-right font-semibold">{{ fmt(it.subtotal) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="text-xs text-slate-600 space-y-1 mt-3">
                            <div class="flex justify-between"><span>Subtotal</span><span>{{ fmt(order.subtotal) }}</span></div>
                            <div class="flex justify-between" v-if="Number(order.tax_amount) > 0"><span>Tax</span><span>{{ fmt(order.tax_amount) }}</span></div>
                            <div class="flex justify-between"><span>Delivery Fee</span><span>{{ fmt(order.shipping_cost) }}</span></div>
                            <div class="flex justify-between" v-if="Number(order.discount_amount) > 0"><span>Discount</span><span>-{{ fmt(order.discount_amount) }}</span></div>
                            <div class="flex justify-between font-extrabold text-slate-900 border-t border-slate-100 pt-2"><span>Total</span><span>{{ fmt(order.total_amount) }}</span></div>
                            <div class="flex justify-between"><span>Advance / Paid</span><span>{{ fmt(order.paid_amount) }}</span></div>
                            <div class="flex justify-between font-bold" :class="Number(order.due_amount) > 0 ? 'text-rose-600' : 'text-emerald-600'"><span>Due (COD)</span><span>{{ fmt(order.due_amount) }}</span></div>
                        </div>
                    </div>

                    <!-- Customer & delivery -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">Customer & Delivery</h2>
                        <p class="text-xs"><span class="text-slate-500 font-semibold">Customer:</span> <strong>{{ order.customer?.name }}</strong>
                            <span v-if="order.customer?.phone"> · {{ order.customer.phone }}
                                <a :href="`https://wa.me/${String(order.customer.phone).replace(/[^0-9]/g, '')}`" target="_blank" class="text-emerald-600 font-bold hover:underline">WhatsApp</a>
                            </span>
                        </p>
                        <p class="text-xs"><span class="text-slate-500 font-semibold">Address:</span> {{ delivery?.delivery_address || order.customer?.address }}</p>
                        <p class="text-xs" v-if="delivery?.delivery_area"><span class="text-slate-500 font-semibold">Area:</span> {{ delivery.delivery_area }}</p>
                        <p class="text-xs" v-if="delivery?.latitude"><span class="text-slate-500 font-semibold">GPS:</span> {{ delivery.latitude }}, {{ delivery.longitude }}</p>
                        <p class="text-xs" v-if="order.notes"><span class="text-slate-500 font-semibold">Notes:</span> {{ order.notes }}</p>
                        <p class="text-xs text-rose-700 font-semibold" v-if="delivery?.reject_reason"><span class="text-slate-500">Outlet rejection:</span> {{ delivery.reject_reason }}</p>
                        <p class="text-xs text-rose-700 font-semibold" v-if="delivery?.failed_reason"><span class="text-slate-500">Failed:</span> {{ delivery.failed_reason }}</p>
                    </div>

                    <!-- Returns -->
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Returns / RMA</h2>
                            <Link v-if="order.status === 'completed'" :href="route('returns.index') + '?sales_order_id=' + order.id" class="px-2.5 py-1.5 bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold rounded-lg hover:bg-rose-100">New Return</Link>
                        </div>
                        <div v-for="ret in order.returns || []" :key="ret.id" class="flex flex-wrap items-center justify-between gap-2 text-xs border-b border-slate-50 py-2 last:border-0">
                            <span class="font-bold text-slate-800">{{ ret.return_number }}</span>
                            <span class="capitalize text-slate-600">{{ ret.status }} · ({{ (ret.refund_type || '').replace('_', ' ') }})</span>
                            <span class="font-semibold">{{ fmt(ret.refund_amount) }}</span>
                            <a :href="route('returns.credit-note', ret.id)" target="_blank" class="text-indigo-600 font-bold hover:underline">Credit Note</a>
                        </div>
                        <p v-if="!(order.returns || []).length" class="text-xs text-slate-400">No returns recorded for this order.</p>
                    </div>

                    <!-- Rider -->
                    <div v-if="delivery?.delivery_employee_name" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-1.5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Delivery Staff</h2>
                        <p class="text-xs"><strong>{{ delivery.delivery_employee_name }}</strong> <span class="text-slate-400">({{ delivery.delivery_employee_code }} · {{ delivery.delivery_employee_designation }})</span></p>
                        <p class="text-xs text-slate-600">Phone: {{ delivery.delivery_employee_phone }}
                            <a v-if="delivery.delivery_employee_phone" :href="`https://wa.me/${String(delivery.delivery_employee_phone).replace(/[^0-9]/g, '')}`" target="_blank" class="text-emerald-600 font-bold hover:underline">WhatsApp</a>
                            <span v-if="delivery.vehicle_no">· Vehicle: {{ delivery.vehicle_no }}<span v-if="delivery.vehicle_type"> ({{ delivery.vehicle_type }})</span></span>
                        </p>
                        <p class="text-xs font-semibold" :class="delivery.restocked_at ? 'text-emerald-700' : 'text-slate-500'" v-if="delivery.restocked_at">Returned goods restocked: {{ new Date(delivery.restocked_at).toLocaleString() }}</p>
                    </div>

                    <!-- Timeline -->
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
                    <!-- COD cash panel -->
                    <div v-if="delivery" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-1.5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">COD Cash</h2>
                        <div class="flex justify-between text-xs"><span class="text-slate-500">Expected from customer</span><strong>{{ fmt(delivery.expected_cod_amount) }}</strong></div>
                        <div class="flex justify-between text-xs"><span class="text-slate-500">Collected by rider</span><strong>{{ delivery.collected_amount !== null ? fmt(delivery.collected_amount) : '—' }}</strong></div>
                        <div class="flex justify-between text-xs"><span class="text-slate-500">Verified at outlet</span><strong>{{ delivery.verified_amount !== null ? fmt(delivery.verified_amount) : '—' }}</strong></div>
                        <div v-if="delivery.verified_amount !== null" class="flex justify-between text-xs font-bold" :class="Number(delivery.discrepancy_amount) === 0 ? 'text-emerald-600' : 'text-rose-600'">
                            <span>Discrepancy</span><span>{{ fmt(delivery.discrepancy_amount) }}</span>
                        </div>
                        <p v-if="delivery.discrepancy_note" class="text-[11px] text-slate-500">{{ delivery.discrepancy_note }}</p>
                    </div>

                    <!-- Accept / Reject -->
                    <div v-if="can.accept" class="bg-white rounded-2xl border border-amber-200 p-5 space-y-3">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-amber-700">Outlet Acceptance</h2>
                        <p class="text-xs text-slate-600">Accepting reserves stock at <strong>{{ order.warehouse?.name }}</strong> immediately.</p>
                        <form @submit.prevent="acceptForm.post(route('remote-sales.accept', order.id))">
                            <button type="submit" :disabled="acceptForm.processing" class="w-full px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 disabled:opacity-50">Accept Order</button>
                        </form>
                        <form @submit.prevent="rejectForm.post(route('remote-sales.reject', order.id))" class="space-y-2">
                            <input type="text" v-model="rejectForm.reject_reason" placeholder="Rejection reason (required)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-rose-400 focus:ring-1 focus:ring-rose-400" />
                            <p v-if="rejectForm.errors.reject_reason" class="text-[11px] text-rose-600">{{ rejectForm.errors.reject_reason }}</p>
                            <button type="submit" :disabled="rejectForm.processing" class="w-full px-4 py-2 bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold rounded-xl hover:bg-rose-100 disabled:opacity-50">Reject Order</button>
                        </form>
                    </div>

                    <!-- Reassign (Owner) -->
                    <div v-if="can.reassign" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Reassign Outlet (Admin)</h2>
                        <form @submit.prevent="reassignForm.post(route('remote-sales.reassign', order.id))" class="space-y-2">
                            <select v-model="reassignForm.warehouse_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select new outlet</option>
                                <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                            </select>
                            <input type="text" v-model="reassignForm.reason" placeholder="Reason (optional)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            <button type="submit" :disabled="reassignForm.processing" class="w-full px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 disabled:opacity-50">Reassign & Send</button>
                        </form>
                    </div>

                    <!-- Assign rider -->
                    <div v-if="can.assignRider" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Assign Delivery Staff</h2>
                        <form @submit.prevent="riderForm.post(route('remote-sales.assign-rider', order.id))" class="space-y-2">
                            <select v-model="riderForm.employee_id" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                <option value="">Select staff</option>
                                <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} — {{ e.designation || 'Staff' }} ({{ e.employee_code }})</option>
                            </select>
                            <p v-if="riderForm.errors.employee_id" class="text-[11px] text-rose-600">{{ riderForm.errors.employee_id }}</p>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" v-model="riderForm.vehicle_no" placeholder="Vehicle No." class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                                <input type="text" v-model="riderForm.vehicle_type" placeholder="Vehicle Type" class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            </div>
                            <button type="submit" :disabled="riderForm.processing" class="w-full px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 disabled:opacity-50">Assign Rider</button>
                        </form>
                    </div>

                    <!-- Handover -->
                    <div v-if="can.handover" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Hand Over to Rider</h2>
                        <p class="text-xs text-slate-600">Stock will be deducted and a delivery challan created for <strong>{{ delivery.delivery_employee_name }}</strong>.</p>
                        <form @submit.prevent="riderForm.post(route('remote-sales.handover', order.id))">
                            <button type="submit" class="w-full px-4 py-2 bg-violet-600 text-white text-xs font-bold rounded-xl hover:bg-violet-700">Confirm Handover</button>
                        </form>
                    </div>

                    <!-- Delivered -->
                    <div v-if="can.delivered" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Mark Delivered</h2>
                        <form @submit.prevent="deliveredForm.post(route('remote-sales.delivered', order.id))" class="space-y-2">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Collected from Customer ({{ fmt(delivery.expected_cod_amount) }} expected)</label>
                                <input type="number" min="0" step="any" v-model="deliveredForm.collected_amount" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            </div>
                            <input type="text" v-model="deliveredForm.delivery_note" placeholder="Note (optional)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" />
                            <button type="submit" :disabled="deliveredForm.processing" class="w-full px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-700 disabled:opacity-50">Mark Delivered</button>
                        </form>
                    </div>

                    <!-- Verify cash -->
                    <div v-if="can.verifyCash" class="bg-orange-50 rounded-2xl border border-orange-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-orange-700">Verify COD Cash</h2>
                        <p class="text-xs text-slate-600">Count the cash received from the rider and deposit it. Any difference vs expected ({{ fmt(delivery.expected_cod_amount) }}) is recorded as discrepancy.</p>
                        <form @submit.prevent="verifyForm.post(route('remote-sales.verify-cash', order.id))" class="space-y-2">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Verified Amount *</label>
                                <input type="number" min="0" step="any" v-model="verifyForm.verified_amount" class="w-full px-3 py-2 bg-white border border-orange-200 rounded-xl text-xs focus:border-orange-500 focus:ring-1 focus:ring-orange-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Deposit Account *</label>
                                <select v-model="verifyForm.financial_account_id" class="w-full px-3 py-2 bg-white border border-orange-200 rounded-xl text-xs focus:border-orange-500 focus:ring-1 focus:ring-orange-500">
                                    <option value="">Select account</option>
                                    <option v-for="a in financialAccounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.type }})</option>
                                </select>
                            </div>
                            <input type="text" v-model="verifyForm.discrepancy_note" placeholder="Note if short/excess (optional)" class="w-full px-3 py-2 bg-white border border-orange-200 rounded-xl text-xs focus:border-orange-500 focus:ring-1 focus:ring-orange-500" />
                            <button type="submit" :disabled="verifyForm.processing" class="w-full px-4 py-2 bg-orange-600 text-white text-xs font-bold rounded-xl hover:bg-orange-700 disabled:opacity-50">Verify & Deposit Cash</button>
                        </form>
                    </div>

                    <!-- Failed delivery -->
                    <div v-if="can.fail" class="bg-white rounded-2xl border border-rose-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-rose-700">Failed Delivery</h2>
                        <p class="text-xs text-slate-600">Customer refused / unreachable? Record the reason, then restock when goods return to the outlet.</p>
                        <form @submit.prevent="failForm.post(route('remote-sales.fail', order.id))" class="space-y-2">
                            <input type="text" v-model="failForm.failed_reason" placeholder="Failure reason (required)" class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-xs focus:bg-white focus:border-rose-400 focus:ring-1 focus:ring-rose-400" />
                            <p v-if="failForm.errors.failed_reason" class="text-[11px] text-rose-600">{{ failForm.errors.failed_reason }}</p>
                            <button type="submit" :disabled="failForm.processing" class="w-full px-4 py-2 bg-rose-600 text-white text-xs font-bold rounded-xl hover:bg-rose-700 disabled:opacity-50">Mark Failed Delivery</button>
                        </form>
                    </div>

                    <!-- Restock failed delivery -->
                    <div v-if="can.restock" class="bg-rose-50 rounded-2xl border border-rose-200 p-5 space-y-2">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-rose-700">Receive Returned Goods</h2>
                        <p class="text-xs text-slate-600">Goods are back at the outlet. Restocking returns every item to stock and cancels this sale.</p>
                        <form @submit.prevent="restockForm.post(route('remote-sales.restock', order.id), { onBefore: () => confirm('Confirm goods received back at outlet and restock them?') })">
                            <button type="submit" :disabled="restockForm.processing" class="w-full px-4 py-2 bg-rose-600 text-white text-xs font-bold rounded-xl hover:bg-rose-700 disabled:opacity-50">Receive & Restock Goods</button>
                        </form>
                    </div>

                    <!-- Cancel -->
                    <div v-if="can.cancel" class="bg-white rounded-2xl border border-slate-200 p-5">
                        <form @submit.prevent="cancelForm.post(route('remote-sales.cancel', order.id), { onBefore: () => confirm('Cancel this remote sale? Reserved stock will be released.') })">
                            <button type="submit" :disabled="cancelForm.processing" class="w-full px-4 py-2 bg-white text-rose-700 border border-rose-200 text-xs font-bold rounded-xl hover:bg-rose-50 disabled:opacity-50">Cancel Sale</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
