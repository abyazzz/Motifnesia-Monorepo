<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Motifnesia - @yield('title')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/motifnesia_logo.png') }}">
    
    {{-- Fonts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    {{-- Icons --}}
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    @vite('resources/css/app.css')
    
    <style>
        body { font-family: 'Nunito', sans-serif; background-color: #0f172a; color: #f1f5f9; margin:0; }
        h1, h2, h3, h4, h5, h6 { font-family: 'Plus Jakarta Sans', sans-serif; }
        
        /* Custom Scrollbar for dark theme */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #0f172a; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #475569; }

        .glass-card {
            background: #1b2436;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* LIGHT MODE GLOBAL OVERRIDES */
        .light-mode {
            background-color: #f1f5f9 !important;
            color: #1e293b !important;
        }
        /* Body & background layers */
        .light-mode body { background-color: #f1f5f9 !important; color: #1e293b !important; }
        .light-mode .bg-slate-900,
        .light-mode .bg-slate-900\/30,
        .light-mode .bg-slate-900\/50 { background-color: #f1f5f9 !important; }
        .light-mode .bg-slate-800,
        .light-mode .bg-slate-800\/50,
        .light-mode .bg-slate-800\/30,
        .light-mode .bg-slate-800\/80 { background-color: #ffffff !important; }
        .light-mode .bg-slate-700,
        .light-mode .bg-slate-700\/50 { background-color: #f8fafc !important; }
        
        /* Text overrides */
        .light-mode .text-white { color: #0f172a !important; }
        .light-mode .text-slate-100 { color: #1e293b !important; }
        .light-mode .text-slate-200 { color: #334155 !important; }
        .light-mode .text-slate-300 { color: #475569 !important; }
        .light-mode .text-slate-400 { color: #64748b !important; }
        .light-mode .text-slate-500 { color: #94a3b8 !important; }
        .light-mode .text-slate-600 { color: #cbd5e1 !important; }
        
        /* Borders */
        .light-mode .border-white\/10 { border-color: rgba(0, 0, 0, 0.1) !important; }
        .light-mode .border-white\/5 { border-color: rgba(0, 0, 0, 0.05) !important; }
        .light-mode .border-white\/20 { border-color: rgba(0, 0, 0, 0.15) !important; }
        .light-mode .divide-white\/5 > * + * { border-color: rgba(0, 0, 0, 0.07) !important; }
        
        /* Backgrounds */
        .light-mode .bg-white\/5 { background-color: rgba(0, 0, 0, 0.04) !important; }
        .light-mode .bg-white\/10 { background-color: rgba(0, 0, 0, 0.08) !important; }
        .light-mode .bg-white\/20 { background-color: rgba(0, 0, 0, 0.1) !important; }
        .light-mode .hover\:bg-white\/5:hover { background-color: rgba(0, 0, 0, 0.06) !important; }
        .light-mode .hover\:bg-white\/10:hover { background-color: rgba(0, 0, 0, 0.10) !important; }
        .light-mode .hover\:bg-slate-700\/50:hover { background-color: rgba(0, 0, 0, 0.04) !important; }
        
        .light-mode .glass-card {
            background: #ffffff !important;
            border: 1px solid rgba(0, 0, 0, 0.08) !important;
        }
        
        /* Sidebar override */
        .light-mode aside { background-color: #ffffff !important; border-right: 1px solid #e2e8f0 !important; }
        .light-mode aside .bg-\[\#0a0f1e\] { background-color: #ffffff !important; }
        
        /* Inputs */
        .light-mode input, .light-mode select, .light-mode textarea {
            background-color: #f8fafc !important;
            border-color: #e2e8f0 !important;
            color: #0f172a !important;
        }
        .light-mode input::placeholder,
        .light-mode textarea::placeholder { color: #94a3b8 !important; opacity: 1; }
        .light-mode select { color-scheme: light; }
        .light-mode select option {
            background-color: #ffffff !important;
            color: #0f172a !important;
        }
        .light-mode select option[value=""] { color: #64748b !important; }
        .light-mode input[type="file"]::file-selector-button {
            background-color: #ffffff !important;
            border: 1px solid #cbd5e1 !important;
            color: #334155 !important;
        }
        .light-mode input[type="checkbox"],
        .light-mode input[type="radio"] {
            accent-color: #d97706;
        }
        
        /* Table rows */
        .light-mode thead, .light-mode .bg-slate-800\/50 { background-color: #f8fafc !important; }
        .light-mode .hover\:bg-slate-700\/50:hover { background-color: #f1f5f9 !important; }
        
        /* Chat bubbles in light mode */
        .light-mode #chatMessages { background-color: #f1f5f9 !important; }
        .light-mode .bg-slate-700.border.rounded-2xl { 
            background-color: #e2e8f0 !important; 
            border-color: #e2e8f0 !important; 
        }
        
        /* Scrollbars */
        .light-mode ::-webkit-scrollbar-track { background: #f1f5f9; }
        .light-mode ::-webkit-scrollbar-thumb { background: #cbd5e1; }

        :focus-visible {
            outline: 2px solid #d97706;
            outline-offset: 2px;
        }
    </style>
    <script>
        // Check local storage for theme
        if (localStorage.getItem('adminTheme') === 'light') {
            document.documentElement.classList.add('light-mode');
        }
    </script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex overflow-hidden relative" x-data="{ sidebarOpen: true }">
    {{-- Sidebar --}}
    @include('admin.components.sidebar')

    <div class="flex-1 flex flex-col h-screen overflow-hidden">
        {{-- Header --}}
        @include('admin.components.navbar') 

        {{-- Main Content --}}
        <main class="flex-1 overflow-y-auto p-4 md:p-8 relative">
            <div class="max-w-7xl mx-auto space-y-6">
                @include('admin.components.sectionLinks')
                @yield('content')
            </div>
        </main>
    </div>

    @stack('scripts')
</body>
</html>
