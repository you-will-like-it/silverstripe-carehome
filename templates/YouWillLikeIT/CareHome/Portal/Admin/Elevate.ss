<% include YouWillLikeIT\\CareHome\\PortalHead %>
<div class="mx-auto mt-6 max-w-sm">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-700 text-white shadow">
            <svg aria-hidden="true" class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        </div>
        <h1 class="text-2xl font-bold">$Title</h1>
        <p class="mt-1 text-slate-600"><%t CareHomeAdmin.ELEVATE_INTRO "Za administraciju unesite svoju lozinku. Vrijedi dok radite, a ističe nakon 30 minuta neaktivnosti." %></p>
    </div>
    <form method="post" action="$ElevateAction" class="ch-card space-y-4 p-5">
        <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
        <input type="hidden" name="back" value="$Back">
        <div>
            <label class="ch-label" for="elevate-password"><%t CareHomeAdmin.PASSWORD "Lozinka" %></label>
            <input id="elevate-password" type="password" name="password" class="ch-input" autocomplete="current-password" required autofocus>
        </div>
        <button type="submit" class="ch-btn-primary w-full"><%t CareHomeAdmin.CONFIRM "Potvrdi" %></button>
    </form>
    <% if $WorkerPortalLink %>
    <p class="mt-4 text-center"><a href="$WorkerPortalLink" class="font-semibold text-brand-700 underline underline-offset-4"><%t CareHomeAdmin.BACK_PORTAL "Nazad na portal" %></a></p>
    <% end_if %>
</div>
<% include YouWillLikeIT\\CareHome\\PortalFoot %>
