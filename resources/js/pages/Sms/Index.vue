<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    items: {
        data: Array<{
            id: number;
            maskCardNo: string;
            cardId: string;
            code: string;
            merchantName: string;
            currency: string;
            amount: string;
            isOtp: boolean;
            receivedAt: string;
        }>;
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { card_no: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: '验证码', href: '/sms' }];
const cardNo = ref(props.filters.card_no || '');

function go(p?: number) {
    router.get('/sms', { card_no: cardNo.value, page: p }, { preserveState: true, preserveScroll: true });
}

function copy(code: string) {
    navigator.clipboard?.writeText(code);
}
</script>

<template>
    <Head title="验证码" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">短信 / OTP <span class="text-xs font-normal text-muted-foreground">PhotonPay 回调入库，共 {{ items.total }} 条</span></CardTitle>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="flex flex-wrap items-center gap-2 px-4 pb-3">
                        <Input v-model="cardNo" class="w-56" placeholder="卡号后几位" @keyup.enter="go(1)" />
                        <Button size="sm" @click="go(1)">查询</Button>
                    </div>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-4 py-2 font-normal">时间</th>
                                <th class="px-4 py-2 font-normal">卡号</th>
                                <th class="px-4 py-2 font-normal">验证码</th>
                                <th class="px-4 py-2 font-normal">商户</th>
                                <th class="px-4 py-2 font-normal">金额</th>
                                <th class="px-4 py-2 font-normal">类型</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in items.data" :key="s.id" class="border-b last:border-0 hover:bg-muted/40">
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ s.receivedAt }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ s.maskCardNo || s.cardId }}</td>
                                <td class="px-4 py-2">
                                    <button class="font-mono text-base tracking-wider hover:underline" :title="'点击复制'" @click="copy(s.code)">{{ s.code }}</button>
                                </td>
                                <td class="px-4 py-2 text-xs">{{ s.merchantName || '-' }}</td>
                                <td class="px-4 py-2 text-xs">{{ s.currency }} {{ s.amount }}</td>
                                <td class="px-4 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-xs" :class="s.isOtp ? 'bg-blue-100 text-blue-800' : 'bg-muted'">{{ s.isOtp ? 'OTP' : '消费' }}</span>
                                </td>
                            </tr>
                            <tr v-if="!items.data.length"><td colspan="6" class="px-4 py-10 text-center text-sm text-muted-foreground">还没有验证码</td></tr>
                        </tbody>
                    </table>
                    <div class="flex items-center justify-between px-4 py-3 text-xs text-muted-foreground">
                        <span>第 {{ items.current_page }} / {{ items.last_page }} 页</span>
                        <div class="flex gap-2">
                            <Button size="sm" variant="outline" :disabled="!items.prev_page_url" @click="go(items.current_page - 1)">上一页</Button>
                            <Button size="sm" variant="outline" :disabled="!items.next_page_url" @click="go(items.current_page + 1)">下一页</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>