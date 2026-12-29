<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogScrollContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Row {
    id: number;
    accountId: string;
    name: string;
    cardMask: string;
    last4: string;
    bindingTimezone: string;
    timezoneName: string;
    status: string;
    bindingId: number | null;
    attempts: number;
    error: string;
    allocationBlocked: boolean;
    updatedAt: string;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

const props = defineProps<{
    rows: Paginated<Row>;
    timezones: Array<{ value: string; label: string }>;
    payWays: Array<{
        id: number;
        name: string;
        payCompany: string;
        accountName: string;
        apiUrl: string;
        appId: string;
        sandbox: boolean;
        enabled: boolean;
        hasSecret: boolean;
    }>;
    sessions: Array<{ id: number; facebookId: string; name: string; enabled: boolean; lastCheckedAt: string }>;
    filters: { status: string; keyword: string; perPage: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '绑定卡片', href: '/cards' }];

const keyword = ref(props.filters.keyword || '');
const perPage = ref(props.filters.perPage || 20);
const limit = ref(10);
const batchTimezone = ref('');
const selected = ref<string[]>([]);
const busy = ref(false);
const savingTz = ref<string | null>(null);
const showPayWay = ref(false);
const showSession = ref(false);

const bindable = computed(() => props.rows.data.filter((r) => r.status !== 'bound'));

const statusLabels: Record<string, string> = {
    none: '未绑',
    pending: '待执行',
    binding: '执行中',
    bound: '已绑卡',
    failed: '失败',
};
const statusClasses: Record<string, string> = {
    none: 'bg-muted text-muted-foreground',
    pending: 'bg-amber-100 text-amber-800',
    binding: 'bg-blue-100 text-blue-800',
    bound: 'bg-emerald-100 text-emerald-800',
    failed: 'bg-red-100 text-red-700',
};

function search(page?: number) {
    router.get('/cards', { keyword: keyword.value, perPage: perPage.value, page }, { preserveState: true, preserveScroll: true });
}

function toggle(accountId: string) {
    const i = selected.value.indexOf(accountId);
    if (i >= 0) selected.value.splice(i, 1);
    else selected.value.push(accountId);
}

function toggleAll() {
    if (selected.value.length === bindable.value.length) {
        selected.value = [];
        return;
    }
    selected.value = bindable.value.map((r) => r.accountId);
}

function pickFirst() {
    selected.value = bindable.value.slice(0, limit.value).map((r) => r.accountId);
}

function startSelected() {
    if (!selected.value.length) return;
    busy.value = true;
    router.post(
        '/cards/start',
        { accountIds: selected.value, timezone: batchTimezone.value },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                selected.value = [];
            },
        },
    );
}

function startOne(row: Row) {
    busy.value = true;
    router.post(
        '/cards/start',
        { accountIds: [row.accountId], timezone: row.bindingTimezone || batchTimezone.value },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
}

function retryOne(row: Row) {
    if (!row.bindingId) return;
    router.post('/cards/retry', { bindingId: row.bindingId }, { preserveScroll: true });
}

function csrf(): string {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

async function saveTimezone(row: Row, value: string) {
    savingTz.value = row.accountId;
    row.bindingTimezone = value;
    try {
        await fetch('/cards/timezone', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf(), Accept: 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ accountId: row.accountId, timezone: value }),
        });
    } finally {
        savingTz.value = null;
    }
}

// ---- 支付通道 ----
const payWayForm = useForm({
    name: '',
    payCompany: 'PhotonPay',
    accountName: '',
    apiUrl: '',
    appId: '',
    appSecret: '',
    merchantId: '',
    privateKeyFile: '',
    sandbox: false,
});

function openPayWay() {
    payWayForm.clearErrors();
    payWayForm.reset();
    showPayWay.value = true;
}

function savePayWay() {
    payWayForm.post('/payWays', {
        preserveScroll: true,
        onSuccess: () => {
            showPayWay.value = false;
        },
    });
}

function testPayWay(id: number) {
    router.post(`/payWays/${id}/test`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="绑定卡片" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <Card>
                <CardHeader class="pb-3">
                    <CardTitle class="text-base">
                        绑卡队列
                        <span class="text-xs font-normal text-muted-foreground">共 {{ rows.total }} 个广告户 · 未绑 {{ bindable.length }} 个</span>
                    </CardTitle>
                    <p class="text-xs text-muted-foreground">
                        勾选广告户 → 设时区 → 绑定，插件会领任务去填卡。时区可以逐户改，点「绑定选中」只派发一次。
                    </p>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="flex flex-wrap items-center gap-2 px-4 pb-3">
                        <Input v-model="keyword" class="w-64" placeholder="广告户 ID 或名称" @keyup.enter="search(1)" />
                        <span class="text-xs text-muted-foreground">每页</span>
                        <select v-model.number="perPage" class="h-9 rounded-md border border-input bg-transparent px-2 text-sm" @change="search(1)">
                            <option :value="20">20</option>
                            <option :value="50">50</option>
                            <option :value="100">100</option>
                        </select>
                        <Button size="sm" @click="search(1)">搜索</Button>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 border-y bg-muted/20 px-4 py-2.5 text-sm">
                        <span class="text-xs text-muted-foreground">单次数量</span>
                        <Input v-model.number="limit" type="number" min="1" max="100" class="h-8 w-20" />
                        <span class="text-xs text-muted-foreground">批量默认时区</span>
                        <select v-model="batchTimezone" class="h-8 w-64 rounded-md border border-input bg-transparent px-2 text-xs">
                            <option value="">不设置（保留各户当前）</option>
                            <option v-for="z in props.timezones" :key="z.value" :value="z.value">{{ z.label }}</option>
                        </select>
                        <Button size="sm" variant="outline" :disabled="busy" @click="pickFirst">选择前 {{ limit }} 个</Button>
                        <Button size="sm" :disabled="busy || !selected.length" @click="startSelected">
                            绑定选中 {{ selected.length }} 个
                        </Button>
                        <span class="text-xs text-muted-foreground">已选 {{ selected.length }}</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1000px] text-sm">
                            <thead>
                                <tr class="border-b bg-muted/30 text-left text-xs text-muted-foreground">
                                    <th class="w-8 px-2 py-2">
                                        <input
                                            type="checkbox"
                                            :checked="selected.length > 0 && selected.length === bindable.length"
                                            @change="toggleAll"
                                        />
                                    </th>
                                    <th class="px-3 py-2 font-normal">广告户</th>
                                    <th class="px-3 py-2 font-normal">卡号</th>
                                    <th class="px-3 py-2 font-normal">绑卡时区（可改）</th>
                                    <th class="px-3 py-2 font-normal">状态</th>
                                    <th class="px-3 py-2 font-normal">失败原因</th>
                                    <th class="px-3 py-2 text-right font-normal">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in rows.data" :key="r.id" class="border-b last:border-0 hover:bg-muted/40">
                                    <td class="px-2 py-2">
                                        <input
                                            type="checkbox"
                                            :disabled="r.status === 'bound'"
                                            :checked="selected.includes(r.accountId)"
                                            @change="toggle(r.accountId)"
                                        />
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="font-mono text-xs">{{ r.accountId }}</div>
                                        <div class="text-xs text-muted-foreground">{{ r.name || '—' }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <span v-if="r.last4">**** {{ r.last4 }}</span>
                                        <span v-else>—</span>
                                    </td>
                                    <td class="px-3 py-2">
                                        <select
                                            class="h-8 w-56 rounded-md border border-input bg-transparent px-2 text-xs"
                                            :disabled="savingTz === r.accountId || r.status === 'binding' || r.status === 'bound'"
                                            :value="r.bindingTimezone"
                                            @change="saveTimezone(r, ($event.target as HTMLSelectElement).value)"
                                        >
                                            <option value="">跟随账户时区{{ r.timezoneName ? '（' + r.timezoneName + '）' : '' }}</option>
                                            <option v-for="z in props.timezones" :key="z.value" :value="z.value">{{ z.label }}</option>
                                        </select>
                                        <div v-if="savingTz === r.accountId" class="text-xs text-muted-foreground">保存中…</div>
                                        <div v-else-if="r.bindingTimezone" class="text-xs text-muted-foreground">已保存，执行时应用</div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="rounded px-1.5 py-0.5 text-xs" :class="statusClasses[r.status] || 'bg-muted'">
                                            {{ statusLabels[r.status] || r.status }}
                                        </span>
                                        <div v-if="r.attempts" class="mt-0.5 text-xs text-muted-foreground">尝试 {{ r.attempts }} 次</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs text-red-600">{{ r.error || '—' }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <Button v-if="r.status === 'failed'" size="sm" variant="outline" @click="retryOne(r)">重试绑定</Button>
                                        <Button v-else-if="r.status === 'binding'" size="sm" variant="outline" @click="retryOne(r)">恢复任务</Button>
                                        <Button v-else-if="r.status !== 'bound'" size="sm" :disabled="busy" @click="startOne(r)">去绑定</Button>
                                        <span v-else class="text-xs text-muted-foreground">已完成</span>
                                    </td>
                                </tr>
                                <tr v-if="!rows.data.length">
                                    <td colspan="7" class="px-3 py-12 text-center text-sm text-muted-foreground">
                                        没有广告户。先到「广告户」页补录，或在「BM 管理」里同步账户。
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between px-4 py-3 text-xs text-muted-foreground">
                        <span>第 {{ rows.current_page }} / {{ rows.last_page }} 页 · 共 {{ rows.total }} 条</span>
                        <div class="flex gap-2">
                            <Button size="sm" variant="outline" :disabled="!rows.prev_page_url" @click="search(rows.current_page - 1)">上一页</Button>
                            <Button size="sm" variant="outline" :disabled="!rows.next_page_url" @click="search(rows.current_page + 1)">下一页</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex-row items-center justify-between pb-3">
                    <div>
                        <CardTitle class="text-base">支付通道</CardTitle>
                        <p class="text-xs text-muted-foreground">开卡走这里配置的通道（PhotonPay 等）。密钥加密存库。</p>
                    </div>
                    <Button size="sm" variant="outline" @click="openPayWay">新增通道</Button>
                </CardHeader>
                <CardContent class="space-y-3">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-3 py-2 font-normal">支付公司</th>
                                <th class="px-3 py-2 font-normal">账户名</th>
                                <th class="px-3 py-2 font-normal">通道名</th>
                                <th class="px-3 py-2 font-normal">应用 ID</th>
                                <th class="px-3 py-2 font-normal">沙盒</th>
                                <th class="px-3 py-2 font-normal">状态</th>
                                <th class="px-3 py-2 text-right font-normal"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="w in payWays" :key="w.id" class="border-b last:border-0">
                                <td class="px-3 py-2 text-xs">{{ w.payCompany || '—' }}</td>
                                <td class="px-3 py-2 text-xs">{{ w.accountName || '—' }}</td>
                                <td class="px-3 py-2">{{ w.name }}</td>
                                <td class="px-3 py-2 font-mono text-xs">{{ w.appId || '—' }}</td>
                                <td class="px-3 py-2 text-xs">{{ w.sandbox ? '是' : '否' }}</td>
                                <td class="px-3 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-xs" :class="w.enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-muted'">
                                        {{ w.enabled ? '启用' : '停用' }}
                                    </span>
                                    <span v-if="!w.hasSecret" class="ml-1 rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-700">缺密钥</span>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <Button size="sm" variant="outline" @click="testPayWay(w.id)">测试</Button>
                                </td>
                            </tr>
                            <tr v-if="!payWays.length">
                                <td colspan="7" class="px-3 py-8 text-center text-sm text-muted-foreground">还没有支付通道</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex-row items-center justify-between pb-3">
                    <div>
                        <CardTitle class="text-base">绑卡登录态</CardTitle>
                        <p class="text-xs text-muted-foreground">插件上报的 FB 会话（cookie）。状态失效时这里会显示最近检查时间。</p>
                    </div>
                    <Button size="sm" variant="outline" @click="showSession = !showSession">{{ showSession ? '收起' : '说明' }}</Button>
                </CardHeader>
                <CardContent>
                    <div v-if="showSession" class="mb-3 rounded-md bg-muted/40 p-3 text-xs text-muted-foreground">
                        在插件 popup 里登录 Facebook 后会自动上报到
                        <code class="font-mono">/api/v1/card-bindings/session</code>，上传时带
                        <code class="font-mono">{ fbid, cookie, fb_dtsg, name }</code>，服务端加密存库。
                    </div>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-3 py-2 font-normal">FB 账号</th>
                                <th class="px-3 py-2 font-normal">备注</th>
                                <th class="px-3 py-2 font-normal">状态</th>
                                <th class="px-3 py-2 font-normal">最近检查</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in sessions" :key="s.id" class="border-b last:border-0">
                                <td class="px-3 py-2 font-mono text-xs">{{ s.facebookId }}</td>
                                <td class="px-3 py-2 text-xs">{{ s.name }}</td>
                                <td class="px-3 py-2 text-xs">{{ s.enabled ? '启用' : '停用' }}</td>
                                <td class="px-3 py-2 text-xs text-muted-foreground">{{ s.lastCheckedAt || '未检查' }}</td>
                            </tr>
                            <tr v-if="!sessions.length">
                                <td colspan="4" class="px-3 py-8 text-center text-sm text-muted-foreground">还没有上报的登录态</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>

        <!-- 新增支付通道 -->
        <Dialog v-model:open="showPayWay">
            <DialogScrollContent class="max-w-3xl">
                <DialogHeader>
                    <DialogTitle>新增支付通道</DialogTitle>
                    <DialogDescription>开卡走这里配置的通道（PhotonPay 等），密钥加密存库。</DialogDescription>
                </DialogHeader>

                <form class="grid gap-3 md:grid-cols-2" @submit.prevent="savePayWay">
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">支付公司</label>
                        <Input v-model="payWayForm.payCompany" placeholder="PhotonPay" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">账户名称（展示用）</label>
                        <Input v-model="payWayForm.accountName" placeholder="例如 主号-USD" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">通道名 *</label>
                        <Input v-model="payWayForm.name" placeholder="唯一名称" />
                        <p v-if="payWayForm.errors.name" class="mt-1 text-xs text-red-500">{{ payWayForm.errors.name }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">接口地址 *</label>
                        <Input v-model="payWayForm.apiUrl" placeholder="https://api.photonpay.com" />
                        <p v-if="payWayForm.errors.apiUrl" class="mt-1 text-xs text-red-500">{{ payWayForm.errors.apiUrl }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">应用 ID *</label>
                        <Input v-model="payWayForm.appId" />
                        <p v-if="payWayForm.errors.appId" class="mt-1 text-xs text-red-500">{{ payWayForm.errors.appId }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">应用密钥 *</label>
                        <Input v-model="payWayForm.appSecret" type="password" />
                        <p v-if="payWayForm.errors.appSecret" class="mt-1 text-xs text-red-500">{{ payWayForm.errors.appSecret }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">商户号</label>
                        <Input v-model="payWayForm.merchantId" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">私钥文件路径</label>
                        <Input v-model="payWayForm.privateKeyFile" placeholder="D:\keys\photon.pem" />
                    </div>
                    <div class="flex items-center gap-2 md:col-span-2">
                        <label class="flex items-center gap-1 text-xs">
                            <input v-model="payWayForm.sandbox" type="checkbox" /> 沙盒
                        </label>
                    </div>
                    <DialogFooter class="md:col-span-2">
                        <Button type="button" variant="outline" @click="showPayWay = false">取消</Button>
                        <Button type="submit" :disabled="payWayForm.processing">
                            {{ payWayForm.processing ? '保存中…' : '保存通道' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogScrollContent>
        </Dialog>
    </AppLayout>
</template>