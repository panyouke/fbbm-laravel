<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { BookOpen, CreditCard, Folder, KeyRound, LayoutGrid, Send, Share2, Users, Wallet } from 'lucide-vue-next';
import AppLogo from './AppLogo.vue';

const mainNavItems: NavItem[] = [
    { title: '概览', url: '/dashboard', icon: LayoutGrid },
    { title: 'BM 管理', url: '/bms', icon: Folder },
    { title: '广告账户', url: '/accounts', icon: Users },
    { title: '绑 BM 授权', url: '/share', icon: Share2 },
    { title: '绑卡任务', url: '/cards', icon: CreditCard },
    { title: '卡池', url: '/pool', icon: Wallet },
    { title: '验证码', url: '/sms', icon: Send },
];

const footerNavItems: NavItem[] = [
    { title: '插件密钥', url: '/settings/api', icon: KeyRound },
    { title: 'Laravel 文档', url: 'https://laravel.com/docs', icon: BookOpen },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <a :href="route('dashboard')">
                            <AppLogo />
                        </a>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>