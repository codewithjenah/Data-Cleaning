<header data-auth-brand-banner class="relative left-1/2 isolate w-screen -translate-x-1/2 overflow-hidden border-b border-white/80 bg-[#F8FBFF]">
    <svg class="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true" fill="none" preserveAspectRatio="none" viewBox="0 0 1440 108">
        <path fill="#E5F0FE" d="M650 0h185l-92 108H558z" />
        <path fill="#D8E9FC" d="M835 0h195L920 108H743z" />
        <path fill="#C5DDF8" d="M1040 0h190l-86 108H938z" />
        <path fill="#E2B83F" d="M1110 108c115-8 225-27 330-67V0h-24c-93 53-189 87-306 108Z" />
        <path fill="#102D59" d="M956 108c177-4 336-29 484-77V27c-150 51-307 75-484 81Z" />
    </svg>

    <div class="relative mx-auto flex min-h-[5.75rem] w-full max-w-[1500px] items-center gap-3 px-4 py-3 sm:min-h-[6.25rem] sm:gap-5 sm:px-8 lg:px-12">
        <x-brand-emblem class="size-12 sm:size-14" />
        <span class="hidden h-11 w-px bg-[#102D59]/70 sm:block" aria-hidden="true"></span>
        <span class="relative min-w-0">
            <span class="block text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-[#1555A5] sm:text-xs">CHEDRO III · Data Quality</span>
            <span class="mt-0.5 block max-w-[18rem] text-sm font-extrabold leading-tight text-[#102D59] sm:max-w-none sm:text-lg">Student Masterlist Validation System</span>
        </span>

        @auth
            <div class="ml-auto flex items-center gap-3 text-xs">
                <a class="btn-primary min-h-9 px-3 py-1.5 text-xs" href="{{ route('workbooks.index') }}">Open workspace</a>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-100" type="submit">Sign out</button>
                </form>
            </div>
        @endauth
    </div>
</header>