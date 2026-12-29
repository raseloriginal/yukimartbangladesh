@if (session('ok'))
    <div role="status" data-key="toast" class="fixed inset-x-4 bottom-20 z-[1001] mx-auto flex max-w-md items-center gap-2 rounded-box bg-ink px-4 py-3 font-semibold text-white motion-safe:animate-[toast_5s_forwards] lg:bottom-6">
        <x-icon name="check-circle" />{{ session('ok') }}
    </div>
@endif
