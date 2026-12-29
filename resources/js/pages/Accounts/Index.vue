<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogScrollContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Account {
    id: number;
    accountId: string;
    name: string;
    businessId: string;
    businessName: string;
    parentBusinessId: string;
    parentName: string;
    currency: string;
    timezoneId: number;
    timezoneName: string;
    accountStatus: number;
    partnerBMs: Array<{ id: string; name: string; permission: string }>;
    cardBinding: string;
    bindingTimezone: string;
    allocationBlocked: boolean;
    allocationReason: string;
    shareVerificationFailed: boolean;
}

const props = defineProps<{
    accounts: {
        data: Account[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { keyword: string; confirmed: string };
    bms: Array<{ businessId: string; name: string }>;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '广告账户', href: '/accounts' }];

const keyword = ref(props.filters.keyword || '');
const confirmed = ref(props.filters.confirmed || '');
const showForm = ref(false);

const form = useForm({
    accountId: '',
    name: '',
    businessId: '',
    currency: 'USD',
    timezoneId: 0,
    timezoneName: '',
    accountStatus: 1,
});

function search(page?: number) {
    router.get('/accounts', { keyword: keyword.value, confirmed: confirmed.value, page }, { preserveState: true, preserveScroll: true });
}

function submit() {
    form.post('/accounts', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('accountId', 'name');
            showForm.value = false;
        },
    });
}

function clearBlock(a: Account, kind: 'clear_block' | 'clear_verification') {
    router.post(`/accounts/${a.id}/clear-block`, { kind }, { preserveScroll: true });
}

const statusLabels: Record<string, string> = {
    pending: '待绑卡',
    binding: '绑卡中',
    bound: '已绑卡',
    failed: '绑卡失败',
};
</script>

<template>
    <Head title="广告账户" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold">广告账户 <span class="text-sm font-normal text-muted-foreground">共 {{ accounts.total }} 个</span></h2>
                    <p class="text-xs text-muted-foreground">户是 Go 那边产的，这里负责接、绑 BM、绑卡。缺的可以手工补录。</p>
                </div>
                <Button @click="showForm = !showForm">{{ showForm ? '收起' : '手工补录广告户' }}</Button>
            </div>

            <Dialog v-model:open="showForm">
                <DialogScrollContent class="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>手工补录广告户</DialogTitle>
                        <DialogDescription>户一般在 Go 那边产，这里只补录漏掉的。</DialogDescription>
                    </DialogHeader>
                    <form class="grid gap-3 md:grid-cols-2" @submit.prevent="submit">
                        <div>
                            <label class="mb-1 block text-xs text-muted-foreground">广告户 ID *</label>
                            <Input v-model="form.accountId" placeholder="act_ 后面的数字" />
                            <p v-if="form.errors.accountId" class="mt-1 text-xs text-red-500">{{ form.errors.accountId }}</p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-muted-foreground">名称</label>
                            <Input v-model="form.name" placeholder="账户备注名" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-muted-foreground">所属 BM</label>
                            <select v-model="form.businessId" class="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm">
                                <option value="">— 不指定 —</option>
                                <option v-for="b in props.bms" :key="b.businessId" :value="b.businessId">
                                    {{ b.name || b.businessId }}（{{ b.businessId }}）
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-muted-foreground">币种</label>
                            <Input v-model="form.currency" placeholder="USD" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-muted-foreground">时区 ID</label>
                            <Input v-model.number="form.timezoneId" type="number" min="0" />
                        </div>
                        <DialogFooter class="md:col-span-2">
                            <Button type="button" variant="outline" @click="showForm = false">取消</Button>
                            <Button type="submit" :disabled="form.processing">{{ form.processing ? '保存中…' : '保存' }}</Button>
                        </DialogFooter>
                    </form>
                </DialogScrollContent>
            </Dialog>

            <Card>
                <CardContent class="p-0">
                    <div class="flex flex-wrap items-center gap-2 px-4 py-3">
                        <Input v-model="keyword" class="w-56" placeholder="账户 ID / 名称" @keyup.enter="search(1)" />
                        <select v-model="confirmed" class="h-9 rounded-md border border-input bg-transparent px-3 text-sm" @change="search(1)">
                            <option value="">全部</option>
                            <option value="0">未授权</option>
                            <option value="1">已授权</option>
                        </select>
                        <Button size="sm" @click="search(1)">查询</Button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1050px] text-sm">
                            <thead>
                                <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                    <th class="px-3 py-2 font-normal">名称 / 账户 ID</th>
                                    <th class="px-3 py-2 font-normal">子 BM</th>
                                    <th class="px-3 py-2 font-normal">母 BM</th>
                                    <th class="px-3 py-2 font-normal">合作伙伴</th>
                                    <th class="px-3 py-2 font-normal">状态</th>
                                    <th class="px-3 py-2 font-normal">绑卡</th>
                                    <th class="px-3 py-2 font-normal">币别 / 时区</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in accounts.data" :key="a.id" class="border-b last:border-0 hover:bg-muted/40">
                                    <td class="px-3 py-2">
                                        <div class="font-medium">{{ a.name || '—' }}</div>
                                        <div class="font-mono text-xs text-muted-foreground">{{ a.accountId }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <div>{{ a.businessName || '—' }}</div>
                                        <div class="font-mono text-muted-foreground">{{ a.businessId || '' }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <div>{{ a.parentName || '—' }}</div>
                                        <div class="font-mono text-muted-foreground">{{ a.parentBusinessId || '' }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <div v-if="a.partnerBMs?.length">
                                            <div v-for="p in a.partnerBMs" :key="p.id" class="font-mono">
                                                {{ p.id }}
                                                <span class="text-muted-foreground">
                                                    （{{ p.permission === 'full' ? '完全' : p.permission === 'partial' ? '部分' : '未知' }}）
                                                </span>
                                            </div>
                                        </div>
                                        <span v-else class="text-muted-foreground">未授权</span>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <span
                                            class="rounded px-1.5 py-0.5"
                                            :class="a.accountStatus === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'"
                                        >
                                            {{ a.accountStatus === 1 ? '正常' : '状态 ' + a.accountStatus }}
                                        </span>
                                        <div v-if="a.allocationBlocked" class="mt-1">
                                            <span class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-800">分配受阻</span>
                                            <button class="ml-1 text-xs text-amber-700 underline" @click="clearBlock(a, 'clear_block')">解除</button>
                                        </div>
                                        <div v-if="a.shareVerificationFailed" class="mt-1">
                                            <span class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-800">授权未核实</span>
                                            <button class="ml-1 text-xs text-amber-700 underline" @click="clearBlock(a, 'clear_verification')">解除</button>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <span v-if="a.cardBinding" class="rounded bg-muted px-1.5 py-0.5">
                                            {{ statusLabels[a.cardBinding] || a.cardBinding }}
                                        </span>
                                        <span v-else class="text-muted-foreground">—</span>
                                    </td>
                                    <td class="px-3 py-2 text-xs text-muted-foreground">
                                        {{ a.currency || '—' }} · {{ a.timezoneName || a.bindingTimezone || '—' }}
                                    </td>
                                </tr>
                                <tr v-if="!accounts.data.length">
                                    <td colspan="7" class="px-3 py-12 text-center text-sm text-muted-foreground">
                                        没有账户。先去「BM 管理」同步，或点右上角手工补录。
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between px-4 py-3 text-xs text-muted-foreground">
                        <span>第 {{ accounts.current_page }} / {{ accounts.last_page }} 页</span>
                        <div class="flex gap-2">
                            <Button size="sm" variant="outline" :disabled="!accounts.prev_page_url" @click="search(accounts.current_page - 1)">上一页</Button>
                            <Button size="sm" variant="outline" :disabled="!accounts.next_page_url" @click="search(accounts.current_page + 1)">下一页</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>