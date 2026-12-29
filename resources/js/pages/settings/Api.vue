<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogScrollContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    workers: Array<{ id: number; name: string; lastSeenAt: string; createdAt: string }>;
    newKey: string | null;
    apiBase: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: '设置', href: '/settings/api' },
    { title: '插件密钥', href: '/settings/api' },
];

const open = ref(false);
const form = useForm({ name: '' });

function openCreate() {
    form.clearErrors();
    form.name = '';
    open.value = true;
}

function generate() {
    form.post('/settings/api/keys', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Head title="插件密钥" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">绑卡插件密钥</CardTitle>
                    <p class="text-xs text-muted-foreground">插件里的 X-Card-Bind-Key。明文只显示一次，服务端只存哈希。</p>
                </CardHeader>
                <CardContent class="space-y-3">
                    <Button @click="openCreate">生成新密钥</Button>
                    <div v-if="newKey" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-800 dark:bg-amber-950">
                        <div class="mb-1 text-xs text-amber-800 dark:text-amber-200">新密钥（复制到插件，只显示这一次）：</div>
                        <code class="break-all font-mono text-xs">{{ newKey }}</code>
                    </div>

                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-y bg-muted/30 text-left text-xs text-muted-foreground">
                                <th class="px-3 py-2 font-normal">ID</th>
                                <th class="px-3 py-2 font-normal">名称</th>
                                <th class="px-3 py-2 font-normal">最近使用</th>
                                <th class="px-3 py-2 font-normal">创建时间</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="w in workers" :key="w.id" class="border-b last:border-0">
                                <td class="px-3 py-2 text-xs">{{ w.id }}</td>
                                <td class="px-3 py-2">{{ w.name }}</td>
                                <td class="px-3 py-2 text-xs text-muted-foreground">{{ w.lastSeenAt || '未使用' }}</td>
                                <td class="px-3 py-2 text-xs text-muted-foreground">{{ w.createdAt }}</td>
                            </tr>
                            <tr v-if="!workers.length"><td colspan="4" class="px-3 py-8 text-center text-sm text-muted-foreground">还没有生成过密钥</td></tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle class="text-base">地址配置</CardTitle></CardHeader>
                <CardContent class="space-y-2 text-sm">
                    <div class="flex flex-wrap gap-2">
                        <span class="w-28 text-muted-foreground">插件后台地址</span>
                        <code class="font-mono text-xs">{{ apiBase }}</code>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="w-28 text-muted-foreground">PhotonPay 回调</span>
                        <code class="font-mono text-xs">{{ apiBase }}api/notify/photonpay</code>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="w-28 text-muted-foreground">插件接口前缀</span>
                        <code class="font-mono text-xs">{{ apiBase }}api/v1/card-bindings</code>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Dialog v-model:open="open">
            <DialogScrollContent class="max-w-md">
                <DialogHeader>
                    <DialogTitle>生成插件密钥</DialogTitle>
                    <DialogDescription>给这个密钥起个名（例如 机器A 或 主号），明文只显示一次。</DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="generate">
                    <div>
                        <label class="mb-1 block text-xs text-muted-foreground">名称</label>
                        <Input v-model="form.name" placeholder="例如 机器A" />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-red-500">{{ form.errors.name }}</p>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">取消</Button>
                        <Button type="submit" :disabled="form.processing">{{ form.processing ? '生成中…' : '生成' }}</Button>
                    </DialogFooter>
                </form>
            </DialogScrollContent>
        </Dialog>
    </AppLayout>
</template>