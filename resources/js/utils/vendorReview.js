// Shared by the vendor pages whose changes wait for review: Coupon page
// (sales), COAs, Location and Business details.

export const STATE_LABELS = {
  pending: 'Waiting for review',
  approved: 'Approved',
  rejected: 'Not approved',
  live: 'Live',
  scheduled: 'Scheduled',
  ended: 'Ended',
}

export function pill(state) {
  const tone = {
    pending: 'bg-amber-100 text-amber-900',
    approved: 'bg-emerald-100 text-emerald-800',
    live: 'bg-emerald-100 text-emerald-800',
    scheduled: 'bg-sky-100 text-sky-800',
    rejected: 'bg-red-100 text-red-800',
    ended: 'bg-slate-100 text-slate-600',
  }[state] || 'bg-slate-100 text-slate-600'
  return `inline-block text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded ${tone}`
}

export function inputClass(error) {
  return ['ui-input w-full', error ? 'border-red-500' : '']
}
