<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
</div>
<form method="get" action="$FilterAction" class="ch-card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
    <% with $Filter %>
    <div><label class="ch-label" for="a-from"><%t CareHomeAdmin.FROM "Od" %></label><input id="a-from" type="date" name="from" value="$from" class="ch-input py-2"></div>
    <div><label class="ch-label" for="a-to"><%t CareHomeAdmin.TO "Do" %></label><input id="a-to" type="date" name="to" value="$to" class="ch-input py-2"></div>
    <% end_with %>
    <div><label class="ch-label" for="a-action"><%t CareHomeAdmin.ACTION "Akcija" %></label><select id="a-action" name="action" class="ch-input py-2"><option value="">—</option><% loop $ActionOptions %><option value="$Value" <% if $Selected %>selected<% end_if %>>$Label</option><% end_loop %></select></div>
    <div><label class="ch-label" for="a-channel"><%t CareHomeAdmin.CHANNEL "Kanal" %></label><select id="a-channel" name="channel" class="ch-input py-2"><option value="">—</option><% loop $ChannelOptions %><option value="$Value" <% if $Selected %>selected<% end_if %>>$Label</option><% end_loop %></select></div>
    <div><label class="ch-label" for="a-type"><%t CareHomeAdmin.TYPE "Tip zapisa" %></label><select id="a-type" name="type" class="ch-input py-2"><option value="">—</option><% loop $TypeOptions %><option value="$Value" <% if $Selected %>selected<% end_if %>>$Label</option><% end_loop %></select></div>
    <div><label class="ch-label" for="a-q"><%t CareHomeAdmin.SEARCH_TEXT "Zapis ili korisnik" %></label><input id="a-q" type="search" name="q" value="$Filter.q" class="ch-input py-2"></div>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button type="submit" class="ch-btn-primary min-h-10 text-sm"><%t CareHomeAdmin.FILTER "Filtriraj" %></button><a href="$FilterAction" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.RESET "Poništi" %></a></div>
</form>
<% if $Rows %>
<div class="ch-card overflow-x-auto">
    <table class="w-full min-w-[48rem] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3"><%t CareHomeAdmin.WHEN "Vrijeme" %></th><th class="px-4 py-3"><%t CareHomeAdmin.ACTION "Akcija" %></th><th class="px-4 py-3"><%t CareHomeAdmin.RECORD "Zapis" %></th><th class="px-4 py-3"><%t CareHomeAdmin.FIELDS "Polja" %></th><th class="px-4 py-3"><%t CareHomeAdmin.USER "Korisnik" %></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <% loop $Rows %>
            <tr class="hover:bg-slate-50">
                <td class="whitespace-nowrap px-4 py-2"><a href="$Link" class="font-medium text-brand-700 hover:underline">$Entry.Created.Format('dd.MM.yyyy HH:mm')</a></td>
                <td class="px-4 py-2"><span class="ch-badge <% if $Entry.Action == 'delete' || $Entry.Action == 'login_failed' %>bg-rose-100 text-rose-800<% else_if $Entry.Action == 'create' %>bg-emerald-100 text-emerald-800<% else %>bg-slate-100 text-slate-700<% end_if %>">$Entry.ActionLabel</span></td>
                <td class="px-4 py-2"><span class="text-xs text-slate-500">$Entry.ObjectTypeLabel</span><span class="block">$Entry.ObjectTitle</span></td>
                <td class="max-w-[16rem] truncate px-4 py-2 text-slate-600">$Entry.ChangedFieldNames</td>
                <td class="px-4 py-2">$Entry.ActorName<span class="block text-xs text-slate-500">$Entry.Channel</span></td>
            </tr>
            <% end_loop %>
        </tbody>
    </table>
</div>
<% include YouWillLikeIT\\CareHome\\Portal\\Admin\\Pagination List=$Pagination %>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_RESULTS "Nema rezultata." %></p>
<% end_if %>
