<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    cards: {
        data: Array<{
            id: number;
            cardNo: string;
            last4: string;
            scheme: string;
            currency: string;
            status: string;
            boundAt: string;
            createdAt: string;
        }>;
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { status: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '卡池', href: '/pool' }];
const status = ref(props.filters.status || '');

function go(p?: number) {
    router.get('/pool', { status: status.value, page: p }, { preserveState: true, preserveScroll: true });
}

const statusText: Record<string, string> = { available: '可用', reserved: '已预留', bound: '已绑定', dead: '失效' };
const statusClass: Record<string, string> = {
    available: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    reserved: 'bg-amber-100 text-amber-800',
    bound: 'bg-blue-100 text-blue-800',
    dead: 'bg-red-100 text-red-700',
};
</script>

<template>
    <Head title="卡池" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">卡池 <span class="text-xs font-normal text-muted-foreground">共 {{ cards.total }} 张</span></CardTitle>
                    <select v-model="status" class="h-8 rounded-md border border-input bg-transparent px-2 text-xs" @change="go(1)">
                        <option value="">全部</option>
                        <option value="available">可用</option>
                        <option value="reserved">已预留</option>
                        <option value="bound">已绑定</option>
                    </select>
                </CardHeader>
                <CardContent class="p-0">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-4 py-2 font-normal">ID</th>
                                <th class="px-4 py-2 font-normal">卡号</th>
                                <th class="px-4 py-2 font-normal">卡组织</th>
                                <th class="px-4 py-2 font-normal">币种</th>
                                <th class="px-4 py-2 font-normal">状态</th>
                                <th class="px-4 py-2 font-normal">开卡时间</th>
                                <th class="px-4 py-2 font-normal">绑定时间</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in cards.data" :key="c.id" class="border-b last:border-0 hover:bg-muted/40">
                                <td class="px-4 py-2 text-xs">{{ c.id }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ c.cardNo || '****' + c.last4 }}</td>
                                <td class="px-4 py-2 text-xs">{{ c.scheme || '-' }}</td>
                                <td class="px-4 py-2 text-xs">{{ c.currency }}</td>
                                <td class="px-4 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-xs" :class="statusClass[c.status] || 'bg-muted'">{{ statusText[c.status] || c.status }}</span>
                                </td>
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ c.createdAt }}</td>
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ c.boundAt || '-' }}</td>
                            </tr>
                            <tr v-if="!cards.data.length"><td colspan="7" class="px-4 py-10 text-center text-sm text-muted-foreground">卡池是空的</td></tr>
                        </tbody>
                    </table>
                    <div class="flex items-center justify-between px-4 py-3 text-xs text-muted-foreground">
                        <span>第 {{ cards.current_page }} / {{ cards.last_page }} 页</span>
                        <div class="flex gap-2">
                            <Button size="sm" variant="outline" :disabled="!cards.prev_page_url" @click="go(cards.current_page - 1)">上一页</Button>
                            <Button size="sm" variant="outline" :disabled="!cards.next_page_url" @click="go(cards.current_page + 1)">下一页</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>