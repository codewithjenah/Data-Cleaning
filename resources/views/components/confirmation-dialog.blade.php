<dialog
    data-confirmation-dialog
    aria-labelledby="confirmation-title"
    aria-describedby="confirmation-message"
    class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-auto rounded-2xl border border-slate-200 bg-white p-0 text-[#102D59] shadow-2xl backdrop:bg-slate-950/55 backdrop:backdrop-blur-[2px]"
>
    <div class="p-6">
        <div data-confirmation-icon class="mb-4 grid size-11 place-items-center rounded-xl bg-blue-50 text-[#1555A5] data-[danger]:bg-red-50 data-[danger]:text-red-700">
            <x-icon name="shield" class="size-5" />
        </div>
        <h2 id="confirmation-title" class="text-xl font-bold tracking-tight"></h2>
        <p id="confirmation-message" class="mt-2 text-sm leading-relaxed text-slate-600"></p>
    </div>
    <form method="dialog" class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-4">
        <button class="btn-secondary" value="cancel" autofocus>Cancel</button>
        <button data-confirmation-action class="btn-primary data-[danger]:border-red-700 data-[danger]:bg-red-700 data-[danger]:text-white data-[danger]:hover:bg-red-800" value="confirm"></button>
    </form>
</dialog>
