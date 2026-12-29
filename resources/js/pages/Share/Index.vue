<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Cand {
    accountId: string;
    name: string;
    businessId: string;
}

const props = defineProps<{
    candidates: Cand[];
    lastResults: Array<{ accountId: string; status: string; message: string }> | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '绑 BM 授权', href: '/share' }];

const selected = ref<string[]>([]);
const target = ref('');
const access = ref('manage');
const submitting = ref(false);

const form = useForm({ accountIds: [] as string[], businessId: '', access: 'manage' });

const allChecked = computed(() => props.candidates.length > 0 && selected.value.length === props.candidates.length);

function toggleAll() {
    selected.value = allChecked.value ? [] : props.candidates.map((c) => c.accountId);
}

function submit() {
    if (!selected.value.length) return alert('先勾选账户');
    if (!/^\d+$/.test(target.value.trim())) return alert('目标 BM ID 必须是纯数字');

    form.accountIds = selected.value;
    form.businessId = target.value.trim();
    form.access = access.value;
    submitting.value = true;
    form.post('/share', {
        preserveScroll: true,
        onFinish: () => (submitting.value = false),
        onSuccess: () => {
            selected.value = [];
        },
    });
}

const statusLabel: Record<string, string> = {
    granted: '已授权',
    existing: '已有权限',
    pending: '待审批',
    submitted: '已提交待核对',
    unverified: '待核实',
    failed: '失败',
    app_denied: '应用无资格',
};

const statusClass: Record<string, string> = {
    granted: 'bg-emerald-100 text-emerald-800',
    existing: 'bg-blue-100 text-blue-800',
    pending: 'bg-amber-100 text-amber-800',
    submitted: 'bg-amber-100 text-amber-800',
    unverified: 'bg-amber-100 text-amber-800',
    failed: 'bg-red-100 text-red-700',
    app_denied: 'bg-red-100 text-red-700',
};
</script>

<template>
    <Head title="绑 BM 授权" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">把广告账户授权给合作伙伴 BM</CardTitle>
                    <p class="text-xs text-muted-foreground">
                        走 <code>POST /act_{id}/agencies</code>。账户必须属于已录入的子 BM，且该 BM 令牌具备 business_management 权限。
                    </p>
                </CardHeader>
                <CardContent>
                    <div class="flex flex-wrap items-center gap-2">
                        <Input v-model="target" class="w-56" placeholder="目标 BM ID（纯数字）" />
                        <select v-model="access" class="h-9 rounded-md border border-input bg-transparent px-3 text-sm">
                            <option value="manage">完全控制（MANAGE + ADVERTISE + ANALYZE）</option>
                            <option value="advertise">推广（ADVERTISE + ANALYZE）</option>
                            <option value="analyze">仅分析（ANALYZE）</option>
                        </select>
                        <Button :disabled="submitting" @click="submit">{{ submitting ? '提交中…' : '提交授权' }}</Button>
                        <span class="text-xs text-muted-foreground">已选 {{ selected.length }} 个</span>
                    </div>
                    <p v-if="form.errors.businessId || form.errors.accountIds" class="mt-2 text-xs text-red-500">
                        {{ form.errors.businessId || form.errors.accountIds }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle class="text-base">待授权账户 <span class="text-xs font-normal text-muted-foreground">{{ candidates.length }} 个</span></CardTitle></CardHeader>
                <CardContent class="p-0">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="w-10 px-4 py-2"><input type="checkbox" :checked="allChecked" @change="toggleAll" /></th>
                                <th class="px-4 py-2 font-normal">账户 ID</th>
                                <th class="px-4 py-2 font-normal">名称</th>
                                <th class="px-4 py-2 font-normal">所属 BM</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in candidates" :key="c.accountId" class="border-b last:border-0 hover:bg-muted/40">
                                <td class="px-4 py-2"><input v-model="selected" type="checkbox" :value="c.accountId" /></td>
                                <td class="px-4 py-2 font-mono text-xs">{{ c.accountId }}</td>
                                <td class="px-4 py-2">{{ c.name || '-' }}</td>
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ c.businessId }}</td>
                            </tr>
                            <tr v-if="!candidates.length">
                                <td colspan="4" class="px-4 py-10 text-center text-sm text-muted-foreground">没有待授权账户</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card v-if="lastResults && lastResults.length">
                <CardHeader><CardTitle class="text-base">上一次授权结果</CardTitle></CardHeader>
                <CardContent class="p-0">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-4 py-2 font-normal">账户</th>
                                <th class="px-4 py-2 font-normal">结果</th>
                                <th class="px-4 py-2 font-normal">说明</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in lastResults" :key="r.accountId" class="border-b last:border-0">
                                <td class="px-4 py-2 font-mono text-xs">{{ r.accountId }}</td>
                                <td class="px-4 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-xs" :class="statusClass[r.status] || 'bg-muted'">{{ statusLabel[r.status] || r.status }}</span>
                                </td>
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ r.message }}</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>