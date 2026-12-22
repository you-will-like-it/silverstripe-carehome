<h1 class="mb-1 text-2xl font-bold"><%t CareHomeAdmin.TITLE "Administracija" %></h1>
<p class="mb-6 text-slate-600"><%t CareHomeAdmin.DASH_INTRO "Prikazani su dijelovi za koje imate prava." %></p>
<% if $Tiles %>
<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    <% loop $Tiles %>
    <a href="$Link" class="ch-card flex gap-4 p-5 transition hover:ring-brand-600">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-800">
            <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="$Icon"/></svg>
        </span>
        <span>
            <span class="block text-lg font-semibold">$Title</span>
            <span class="block text-sm text-slate-600">$Description</span>
        </span>
    </a>
    <% end_loop %>
</div>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_SECTIONS "Nemate prava ni za jedan administrativni dio." %></p>
<% end_if %>
