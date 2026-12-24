<% include YouWillLikeIT\\CareHome\\PortalHead %>
<div class="mx-auto mt-6 max-w-sm">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-700 text-white shadow">
            <svg aria-hidden="true" class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        </div>
        <h1 class="text-2xl font-bold"><%t CareHomeAdmin.LOGIN_HEADING "Uprava" %></h1>
        <p class="mt-1 text-slate-600"><%t CareHomeAdmin.LOGIN_INTRO "Prijava e-mailom i lozinkom (isti nalog kao za CMS)." %></p>
    </div>
    <% if $SignedInWithoutRights %>
    <div class="ch-card mb-4 p-4 text-sm">
        <p class="mb-3"><%t CareHomeAdmin.SIGNED_IN_NO_RIGHTS "Prijavljeni ste kao {name}, ali ovaj nalog nema administrativna prava." name=$SignedInName %></p>
        <form method="post" action="$Link('logout')">
            <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
            <button type="submit" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.SWITCH_ACCOUNT "Odjavi se i prijavi drugim nalogom" %></button>
        </form>
    </div>
    <% end_if %>
    <form method="post" action="$LoginAction" class="ch-card space-y-4 p-5">
        <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
        <input type="hidden" name="BackURL" value="$BackURL">
        <div>
            <label class="ch-label" for="admin-email"><%t CareHomeAdmin.EMAIL "E-mail" %></label>
            <input id="admin-email" type="email" name="Email" value="$LastEmail" class="ch-input" autocomplete="username" required autofocus>
        </div>
        <div>
            <label class="ch-label" for="admin-password"><%t CareHomeAdmin.PASSWORD "Lozinka" %></label>
            <input id="admin-password" type="password" name="Password" class="ch-input" autocomplete="current-password" required>
        </div>
        <button type="submit" class="ch-btn-primary w-full"><%t CareHomeAdmin.LOGIN "Prijava" %></button>
    </form>
    <p class="mt-4 text-center text-sm text-slate-600">
        <%t CareHomeAdmin.WORKER_HINT "Njegovatelji i kuhinja se prijavljuju PIN-om:" %>
        <a href="$WorkerLink" class="font-semibold text-brand-700 underline underline-offset-4"><%t CareHomeAdmin.TO_PORTAL "portal" %></a>
    </p>
</div>
<% include YouWillLikeIT\\CareHome\\PortalFoot %>
