<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Lock, User, Shield } from 'lucide-vue-next';

const form = useForm({
    username: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post('/login');
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F7FA] flex items-center justify-center p-4">
        <div class="w-full max-w-4xl grid md:grid-cols-5 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <!-- Left Visual Panel -->
            <div class="md:col-span-2 bg-gradient-to-br from-blue-600 to-blue-800 text-white p-8 flex flex-col justify-between">
                <div>
                    <div class="w-11 h-11 rounded-2xl bg-white/15 backdrop-blur flex items-center justify-center font-extrabold text-xl mb-5">
                        S
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight">SIPAY SMKAN</h1>
                    <p class="text-blue-100 text-sm mt-2 leading-relaxed">
                        Sistem Informasi Pembayaran Sekolah SMK Abdi Negara Tuban. Terintegrasi dengan data master E-Rapor.
                    </p>
                </div>

                <div class="mt-8 space-y-3 text-xs text-blue-100">
                    <div class="flex items-center gap-2">
                        <Shield class="w-4 h-4 text-blue-200 shrink-0" />
                        <span>Satu sumber kebenaran tagihan &amp; tunggakan</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <Shield class="w-4 h-4 text-blue-200 shrink-0" />
                        <span>Kuitansi nota otomatis + QR Verifikasi</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <Shield class="w-4 h-4 text-blue-200 shrink-0" />
                        <span>Portal transparansi Siswa &amp; Orang Tua</span>
                    </div>
                </div>
            </div>

            <!-- Right Form Panel -->
            <div class="md:col-span-3 p-8">
                <h2 class="text-xl font-bold text-gray-900">Masuk ke Akun Anda</h2>
                <p class="text-sm text-gray-500 mt-1">Gunakan username staf, NIS siswa, atau akun orang tua.</p>

                <form class="mt-6 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Username / NIS</label>
                        <div class="relative">
                            <User class="w-4 h-4 text-gray-400 absolute left-3.5 top-3" />
                            <input
                                v-model="form.username"
                                type="text"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="Masukkan username atau NIS"
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            />
                        </div>
                        <p v-if="form.errors.username" class="mt-1 text-xs text-red-600">{{ form.errors.username }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Password</label>
                        <div class="relative">
                            <Lock class="w-4 h-4 text-gray-400 absolute left-3.5 top-3" />
                            <input
                                v-model="form.password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan password"
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <label class="inline-flex items-center gap-2 text-gray-600 cursor-pointer">
                            <input v-model="form.remember" type="checkbox" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500" />
                            <span>Ingat sesi saya</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white font-semibold text-sm shadow-sm transition-colors cursor-pointer"
                    >
                        {{ form.processing ? 'Memproses...' : 'Masuk' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
