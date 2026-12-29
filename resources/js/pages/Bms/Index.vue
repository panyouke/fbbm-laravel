<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogScrollContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Bm {
    id: number;
    businessId: string;
    name: string;
    kind: string;
    managerName: string;
    hasManagerToken: boolean;
    appId: string;
    hasAppSecret: boolean;
    parentBusinessId: string;
    parentName: string;
    status: string;
    restrictionReason: string;
    lastError: string;
    hasToken: boolean;
    accountCount: number;
    createdAt: string;
}

defineProps<{ bms: Bm[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'BM 管理', href: '/bms' }];

const open = ref(false);
const editingId = ref<number | null>(null);
const syncing = ref<number | null>(null);

const form = useForm({
    businessId: '',
    name: '',
    managerName: '',
    managerToken: '',
    appId: '',
    appSecret: '',
});

function openCreate() {
    editingId.value = null;
    form.clearErrors();
    form.businessId = '';
    form.name = '';
    form.managerName = '';
    form.managerToken = '';
    form.appId = '';
    form.appSecret = '';
    open.value = true;
}

function openEdit(b: Bm) {
    editingId.value = b.id;
    form.clearErrors();
    form.businessId = b.businessId;
    form.name = b.name;
    form.managerName = b.managerName;
    form.managerToken = '';
    form.appId = b.appId;
    form.appSecret = '';
    open.value = true;
}

function submit() {
    if (editingId.value) {
        form.put(`/bms/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
            },
        });
        return;
    }
    form.post('/bms', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}

function sync(id: number) {
    syncing.value = id;
    router.post(`/bms/${id}/sync`, {}, {
        preserveScroll: true,
        onFinish: () => (syncing.value = null),
    });
}

function destroy(id: number) {
    if (!confirm('删除这个 BM？只删本地记录，不影响 Meta。')) return;
    router.delete(`/bms/${id}`, { preserveScroll: true });
}

function statusLabel(b: Bm) {
    if (b.status === 'banned') return '已封';
    if (b.status === 'restricted') return '受限';
    return '正常';
}

function statusClass(b: Bm) {
    if (b.status === 'banned') return 'bg-red-100 text-red-700';
    if (b.status === 'restricted') return 'bg-amber-100 text-amber-800';
    return 'bg-emerald-100 text-emerald-800';
}
</script>

<template>
    <Head title="BM 管理" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold">BM 管理</h2>
                    <p class="text-xs text-muted-foreground">填用来绑 BM、绑卡的母 BM / 子 BM。户在 Go 那边产，这边负责接手、授权、绑卡。</p>
                </div>
                <Button @click="openCreate">新增 BM</Button>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        BM 列表 <span class="text-xs font-normal text-muted-foreground">共 {{ bms.length }} 个</span>
                    </CardTitle>
                </CardHeader>
                <CardContent class="overflow-x-auto p-0">
                    <table class="w-full min-w-[940px] text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-3 py-2 font-normal">BM</th>
                                <th class="px-3 py-2 font-normal">应用 ID / 密钥</th>
                                <th class="px-3 py-2 font-normal">BM 状态</th>
                                <th class="px-3 py-2 font-normal">广告户</th>
                                <th class="px-3 py-2 font-normal">最近异常</th>
                                <th class="px-3 py-2 font-normal">创建时间</th>
                                <th class="px-3 py-2 text-right font-normal">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="b in bms" :key="b.id" class="border-b last:border-0 hover:bg-muted/40">
                                <td class="px-3 py-2">
                                    <div class="font-medium">{{ b.name || '（未命名）' }}</div>
                                    <div class="font-mono text-xs text-muted-foreground">{{ b.businessId }}</div>
                                    <div v-if="b.parentBusinessId" class="text-xs text-muted-foreground">
                                        上级：{{ b.parentName || b.parentBusinessId }}
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-xs">
                                    <div class="font-mono">{{ b.appId || '—' }}</div>
                                    <div>
                                        <span
                                            class="rounded px-1.5 py-0.5"
                                            :class="b.hasAppSecret ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                        >
                                            密钥 {{ b.hasAppSecret ? '已配' : '缺失' }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 text-muted-foreground">系统用户：{{ b.managerName || '—' }}</div>
                                </td>
                                <td class="px-3 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-xs" :class="statusClass(b)">{{ statusLabel(b) }}</span>
                                </td>
                                <td class="px-3 py-2 text-xs">{{ b.accountCount }} 户</td>
                                <td class="px-3 py-2 text-xs text-red-600">{{ b.lastError || b.restrictionReason || '—' }}</td>
                                <td class="px-3 py-2 text-xs text-muted-foreground">{{ b.createdAt }}</td>
                                <td class="px-3 py-2 text-right whitespace-nowrap">
                                    <Button size="sm" variant="outline" :disabled="syncing === b.id" @click="sync(b.id)">
                                        {{ syncing === b.id ? '同步中…' : '同步账户' }}
                                    </Button>
                                    <Button size="sm" variant="ghost" @click="openEdit(b)">编辑</Button>
                                    <Button size="sm" variant="ghost" class="text-red-600" @click="destroy(b.id)">删除</Button>
                                </td>
                            </tr>
                            <tr v-if="!bms.length">
                                <td colspan="7" class="px-3 py-12 text-center text-sm text-muted-foreground">
                                    还没有 BM，点右上角「新增 BM」
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>

        <!-- 新增 / 编辑弹窗 -->
        <Dialog v-model:open="open">
            <DialogScrollContent class="max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{{ editingId ? '编辑 BM' : '新增 BM' }}</DialogTitle>
                    <DialogDescription>口令和密钥加密存库，编辑时留空表示保持原值。</DialogDescription>
                </DialogHeader>

                <form class="grid gap-3 md:grid-cols-2" @submit.prevent="submit">
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">BM 编号 *</label>
                        <Input v-model="form.businessId" placeholder="纯数字，例如 1234567890" :disabled="!!editingId" />
                        <p v-if="form.errors.businessId" class="mt-1 text-xs text-red-500">{{ form.errors.businessId }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">BM 名称</label>
                        <Input v-model="form.name" placeholder="备注名" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">BM 系统用户名</label>
                        <Input v-model="form.managerName" placeholder="登录 BM 后台的系统用户" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">BM 系统用户口令</label>
                        <Input
                            v-model="form.managerToken"
                            type="password"
                            :placeholder="editingId ? '已保存，留空保持不变' : '系统用户口令'"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">应用 ID</label>
                        <Input v-model="form.appId" placeholder="Meta App ID" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">应用密钥</label>
                        <Input
                            v-model="form.appSecret"
                            type="password"
                            :placeholder="editingId ? '已保存，留空保持不变' : 'Meta App Secret'"
                        />
                    </div>

                    <DialogFooter class="md:col-span-2 mt-2">
                        <Button type="button" variant="outline" @click="open = false">取消</Button>
                        <Button type="submit" :disabled="form.processing">{{ form.processing ? '保存中…' : '保存' }}</Button>
                    </DialogFooter>
                </form>
            </DialogScrollContent>
        </Dialog>
    </AppLayout>
</template>