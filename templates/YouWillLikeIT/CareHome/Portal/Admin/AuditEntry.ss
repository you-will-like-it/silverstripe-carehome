<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="$BackLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.BACK "Nazad" %>">←</a>
    <h1 class="min-w-0 flex-1 truncate text-2xl font-bold">$Entry.ActionLabel · $Entry.ObjectTitle</h1>
</div>
<section class="ch-card mb-4 p-4">
    <dl class="grid gap-3 text-sm sm:grid-cols-3">
        <div><dt class="text-slate-500"><%t CareHomeAdmin.WHEN "Vrijeme" %></dt><dd class="font-medium">$Entry.Created.Format('dd.MM.yyyy HH:mm:ss')</dd></div>
        <div><dt class="text-slate-500"><%t CareHomeAdmin.USER "Korisnik" %></dt><dd class="font-medium">$Entry.ActorName <span class="text-slate-500">($Entry.Channel<% if $Entry.IPAddress %>, $Entry.IPAddress<% end_if %>)</span></dd></div>
        <div><dt class="text-slate-500"><%t CareHomeAdmin.TYPE "Tip zapisa" %></dt><dd class="font-medium">$Entry.ObjectTypeLabel <% if $Entry.ObjectID %>#$Entry.ObjectID<% end_if %></dd></div>
    </dl>
</section>
<% if $Changes %>
<div class="ch-card overflow-x-auto">
    <table class="w-full min-w-[36rem] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3"><%t CareHomeAdmin.FIELD "Polje" %></th><th class="px-4 py-3"><%t CareHomeAdmin.BEFORE "Prije" %></th><th class="px-4 py-3"><%t CareHomeAdmin.AFTER "Poslije" %></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <% loop $Changes %><tr><td class="px-4 py-2 font-medium">$Field</td><td class="whitespace-pre-line px-4 py-2 text-rose-800">$Before</td><td class="whitespace-pre-line px-4 py-2 text-emerald-800">$After</td></tr><% end_loop %>
        </tbody>
    </table>
</div>
<% end_if %>
