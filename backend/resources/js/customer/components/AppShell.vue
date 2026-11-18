<template>
    <div class="mx-auto flex min-h-screen w-full max-w-md flex-col px-4 pb-8 pt-4 sm:px-6">
        <header class="mb-5 flex items-center justify-between rounded-2xl border border-line bg-white/90 px-4 py-3 shadow-card backdrop-blur">
            <span class="text-sm font-extrabold tracking-[0.24em] text-brand-600">TAPZY</span>
            <span class="rounded-full bg-canvas px-3 py-1 text-xs font-bold text-muted">
                Halaman pelanggan
            </span>
        </header>

        <main class="flex-1">
            <slot />
        </main>
    </div>
</template>
