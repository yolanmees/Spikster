<div class="mt-6">
    <livewire:settings.user-management />
</div>

<div class="mt-6" x-data="resellerDelegation()" x-init="load()">
    <div class="rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Reseller customers</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Give a reseller access to the customers they manage.</p>
        </div>
        <div class="space-y-4 px-5 py-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Reseller
                    <select x-model.number="resellerId" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        <option value="">Choose a reseller</option>
                        <template x-for="reseller in resellers" :key="reseller.id">
                            <option :value="reseller.id" x-text="reseller.name"></option>
                        </template>
                    </select>
                </label>
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Customer
                    <select x-model.number="customerId" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        <option value="">Choose a customer</option>
                        <template x-for="customer in customers" :key="customer.id">
                            <option :value="customer.id" x-text="customer.name"></option>
                        </template>
                    </select>
                </label>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="assign()" :disabled="busy || !resellerId || !customerId"
                    class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 dark:bg-white dark:text-zinc-900">
                    Assign customer
                </button>
                <button type="button" @click="remove()" :disabled="busy || !resellerId || !customerId"
                    class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium disabled:opacity-50 dark:border-zinc-700">
                    Remove customer
                </button>
            </div>
            <p x-show="message" x-text="message" class="text-sm" :class="failed ? 'text-red-600' : 'text-green-600'"></p>
            <div x-show="Object.keys(assignments).length" class="border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Current assignments</h3>
                <template x-for="reseller in resellers.filter(r => (assignments[r.id] || []).length)" :key="reseller.id">
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium text-zinc-900 dark:text-white" x-text="reseller.name"></span>
                        <template x-for="id in assignments[reseller.id]" :key="id">
                            <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
                                x-text="customerName(id)"></span>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('resellerDelegation', () => ({
        resellers: [],
        customers: [],
        assignments: {},
        resellerId: '',
        customerId: '',
        message: '',
        failed: false,
        busy: false,

        async request(path, body) {
            const token = localStorage.getItem('sanctum_token') || '';
            const options = {
                method: body ? 'POST' : 'GET',
                credentials: 'same-origin',
                headers: {
                    'Authorization': 'Bearer ' + token,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            };
            if (body) options.body = JSON.stringify(body);
            const response = await fetch(path, options);
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Request failed');
            return data;
        },

        async load() {
            try {
                const data = await this.request('/api/resellers');
                this.resellers = data.resellers || [];
                this.customers = data.customers || [];
                this.assignments = data.customers_by_reseller || {};
            } catch (error) {
                this.failed = true;
                this.message = error.message;
            }
        },

        async assign() {
            await this.change('/api/resellers/assign', 'Customer assigned');
        },

        async remove() {
            await this.change('/api/resellers/remove', 'Customer removed');
        },

        async change(path, successMessage) {
            this.busy = true;
            this.message = '';
            try {
                const data = await this.request(path, {
                    reseller_id: this.resellerId,
                    customer_id: this.customerId,
                });
                this.failed = false;
                this.message = data.message || successMessage;
                await this.load();
            } catch (error) {
                this.failed = true;
                this.message = error.message;
            } finally {
                this.busy = false;
            }
        },

        customerName(id) {
            return this.customers.find(customer => customer.id === Number(id))?.name || ('Customer ' + id);
        },
    }));
});
</script>
