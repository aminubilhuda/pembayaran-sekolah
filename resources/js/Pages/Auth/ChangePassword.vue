<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { KeyRound } from 'lucide-vue-next';

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/ganti-password');
};
</script>

<template>
    <AppLayout title="Ganti Password" subtitle="Perbarui kata sandi akun Anda secara berkala">
        <div class="max-w-lg bg-white rounded-2xl border border-gray-200 p-6 shadow-xs">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <KeyRound class="w-5 h-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-gray-900">Keamanan Akun</h2>
                    <p class="text-xs text-gray-500">Minimal 8 karakter dengan kombinasi yang aman.</p>
                </div>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Saat Ini</label>
                    <input
                        v-model="form.current_password"
                        type="password"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                    />
                    <p v-if="form.errors.current_password" class="text-xs text-red-600 mt-1">{{ form.errors.current_password }}</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Baru</label>
                    <input
                        v-model="form.password"
                        type="password"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                    />
                    <p v-if="form.errors.password" class="text-xs text-red-600 mt-1">{{ form.errors.password }}</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Konfirmasi Password Baru</label>
                    <input
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                    />
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold cursor-pointer"
                >
                    Simpan Password Baru
                </button>
            </form>
        </div>
    </AppLayout>
</template>
