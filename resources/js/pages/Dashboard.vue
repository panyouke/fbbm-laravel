<script setup lang="ts">
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    stats: { accounts: number; pendingShare: number; bindings: number; cards: number };
    recent: Array<{ id: number; accountId: string; status: string; last4: string; updatedAt: string }>;
    ready: { hasPayWay: boolean; hasSession: boolean; hasBusiness: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '概览', href: '/dashboard' }];

const statusText: Record<string, string> = {
    pending: '待执行',
    binding: '执行中',
    bound: '已绑卡',
    failed: '失败',
};

const statusClass: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    binding: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    bound: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
};
</script>

<template>
    <Head title="概览" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <div class="grid gap-4 md:grid-cols-4">
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm font-normal text-muted-foreground">广告账户</CardTitle></CardHeader>
                    <CardContent><div class="text-3xl font-semibold">{{ stats.accounts }}</div></CardContent>
                </Card>
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm font-normal text-muted-foreground">待授权账户</CardTitle></CardHeader>
                    <CardContent><div class="text-3xl font-semibold">{{ stats.pendingShare }}</div></CardContent>
                </Card>
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm font-normal text-muted-foreground">绑卡任务</CardTitle></CardHeader>
                    <CardContent><div class="text-3xl font-semibold">{{ stats.bindings }}</div></CardContent>
                </Card>
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm font-normal text-muted-foreground">可用卡</CardTitle></CardHeader>
                    <CardContent><div class="text-3xl font-semibold">{{ stats.cards }}</div></CardContent>
                </Card>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle class="text-base">开跑前检查</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span>① 录入 BM 并同步账户</span>
                            <span :class="ready.hasBusiness ? 'text-emerald-600' : 'text-red-500'">{{ ready.hasBusiness ? '已完成' : '未完成' }}</span>
                        </div>
                        <Link href="/bms" class="block text-xs text-muted-foreground underline">去 BM 管理 →</Link>
                        <div class="flex items-center justify-between">
                            <span>② 配置 PhotonPay 支付方式</span>
                            <span :class="ready.hasPayWay ? 'text-emerald-600' : 'text-red-500'">{{ ready.hasPayWay ? '已完成' : '未完成' }}</span>
                        </div>
                        <Link href="/cards" class="block text-xs text-muted-foreground underline">去绑卡任务 →</Link>
                        <div class="flex items-center justify-between">
                            <span>③ 插件上传绑卡会话</span>
                            <span :class="ready.hasSession ? 'text-emerald-600' : 'text-red-500'">{{ ready.hasSession ? '已完成' : '未完成' }}</span>
                        </div>
                        <Link href="/cards" class="block text-xs text-muted-foreground underline">查看会话 →</Link>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">最近绑卡任务</CardTitle></CardHeader>
                    <CardContent class="p-0">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b text-left text-xs text-muted-foreground">
                                    <th class="px-4 py-2 font-normal">账户</th>
                                    <th class="px-4 py-2 font-normal">后四位</th>
                                    <th class="px-4 py-2 font-normal">状态</th>
                                    <th class="px-4 py-2 font-normal">更新时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="b in recent" :key="b.id" class="border-b last:border-0">
                                    <td class="px-4 py-2 font-mono text-xs">{{ b.accountId }}</td>
                                    <td class="px-4 py-2 font-mono text-xs">{{ b.last4 }}</td>
                                    <td class="px-4 py-2">
                                        <span class="rounded px-1.5 py-0.5 text-xs" :class="statusClass[b.status] || 'bg-muted'">
                                            {{ statusText[b.status] || b.status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2 text-xs text-muted-foreground">{{ b.updatedAt }}</td>
                                </tr>
                                <tr v-if="!recent.length"><td colspan="4" class="px-4 py-8 text-center text-sm text-muted-foreground">还没有绑卡任务</td></tr>
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>