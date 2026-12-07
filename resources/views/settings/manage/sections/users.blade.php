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

<div class="mt-6" x-data="hostingPlans()" x-init="load()">
    <div class="rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Hosting plans</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Set resource limits for customer accounts. No price and no term is stored.</p>
        </div>
        <div class="space-y-4 px-5 py-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Name
                    <input x-model="form.name" type="text" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                </label>
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Max sites
                    <input x-model.number="form.max_sites" type="number" min="0" placeholder="No limit" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                </label>
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Max databases
                    <input x-model.number="form.max_databases" type="number" min="0" placeholder="No limit" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                </label>
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Max mailboxes
                    <input x-model.number="form.max_mailboxes" type="number" min="0" placeholder="No limit" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                </label>
                <label class="text-sm text-zinc-700 dark:text-zinc-300">
                    Max disk (GB)
                    <input x-model.number="form.max_disk_gb" type="number" min="0" placeholder="No limit" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                </label>
            </div>
            <button type="button" @click="create()" :disabled="busy || !form.name"
                class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 dark:bg-white dark:text-zinc-900">
                Add plan
            </button>
            <p x-show="message" x-text="message" class="text-sm" :class="failed ? 'text-red-600' : 'text-green-600'"></p>

            <div class="border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Limits per plan</h3>
                <template x-for="plan in plans" :key="plan.id">
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium text-zinc-900 dark:text-white" x-text="plan.name"></span>
                        <span class="text-zinc-600 dark:text-zinc-400" x-text="limitText(plan)"></span>
                        <span x-show="!plan.active" class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">Inactive</span>
                    </div>
                </template>
                <p x-show="!plans.length" class="mt-2 text-sm text-zinc-500">No plans yet.</p>
            </div>

            <div class="border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Assign a plan to a customer</h3>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label class="text-sm text-zinc-700 dark:text-zinc-300">
                        Customer
                        <select x-model.number="customerId" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            <option value="">Choose a customer</option>
                            <template x-for="customer in customers" :key="customer.id">
                                <option :value="customer.id" x-text="customer.name"></option>
                            </template>
                        </select>
                    </label>
                    <label class="text-sm text-zinc-700 dark:text-zinc-300">
                        Plan
                        <select x-model.number="planId" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            <option value="">No limit</option>
                            <template x-for="plan in plans" :key="plan.id">
                                <option :value="plan.id" x-text="plan.name"></option>
                            </template>
                        </select>
                    </label>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" @click="assign()" :disabled="busy || !customerId"
                        class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium disabled:opacity-50 dark:border-zinc-700">
                        Save plan
                    </button>
                    <button type="button" @click="change()" :disabled="busy || !customerId || !planId"
                        class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium disabled:opacity-50 dark:border-zinc-700">
                        Upgrade or downgrade
                    </button>
                    <button type="button" @click="clear()" :disabled="busy || !customerId"
                        class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium disabled:opacity-50 dark:border-zinc-700">
                        Remove limit
                    </button>
                </div>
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

    Alpine.data('hostingPlans', () => ({
        plans: [],
        customers: [],
        customerId: '',
        planId: '',
        form: { name: '', max_sites: '', max_databases: '', max_mailboxes: '', max_disk_gb: '' },
        message: '',
        failed: false,
        busy: false,

        async request(path, body, method) {
            const token = localStorage.getItem('sanctum_token') || '';
            const options = {
                method: method || (body ? 'POST' : 'GET'),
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
                const data = await this.request('/api/hosting-plans');
                this.plans = data.plans || [];
                this.customers = data.customers || [];
            } catch (error) {
                this.failed = true;
                this.message = error.message;
            }
        },

        async create() {
            this.busy = true;
            this.message = '';
            try {
                const body = { ...this.form };
                Object.keys(body).forEach(key => { if (body[key] === '') delete body[key]; });
                await this.request('/api/hosting-plans', body);
                this.form = { name: '', max_sites: '', max_databases: '', max_mailboxes: '', max_disk_gb: '' };
                this.failed = false;
                this.message = 'Plan added';
                await this.load();
            } catch (error) {
                this.failed = true;
                this.message = error.message;
            } finally {
                this.busy = false;
            }
        },

        async assign() {
            await this.savePlan('/api/hosting-plans/assign', this.planId || null, 'Plan saved');
        },

        async change() {
            await this.savePlan('/api/hosting-plans/change', Number(this.planId), 'Plan changed');
        },

        async clear() {
            this.planId = '';
            await this.savePlan('/api/hosting-plans/assign', null, 'Limit removed');
        },

        async savePlan(path, planId, successMessage) {
            this.busy = true;
            this.message = '';
            try {
                const data = await this.request(path, {
                    customer_id: this.customerId,
                    plan_id: planId,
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

        limitText(plan) {
            const parts = [];
            if (plan.max_sites !== null) parts.push(plan.max_sites + ' sites');
            if (plan.max_databases !== null) parts.push(plan.max_databases + ' databases');
            if (plan.max_mailboxes !== null) parts.push(plan.max_mailboxes + ' mailboxes');
            if (plan.max_disk_gb !== null) parts.push(plan.max_disk_gb + ' GB');
            return parts.length ? parts.join(', ') : 'No limits';
        },
    }));
});
</script>
