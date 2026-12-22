<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
    <a href="$NewLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.NEW_WORKER "Novi radnik" %></a>
</div>
<% if $Rows %>
<div class="ch-card overflow-x-auto">
    <table class="w-full min-w-[44rem] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3"><%t CareHomeAdmin.NAME_W "Ime" %></th><th class="px-4 py-3"><%t CareHomeAdmin.ROLE "Uloga" %></th><th class="px-4 py-3"><%t CareHomeAdmin.ACCESS "Pristup" %></th><th class="px-4 py-3"><%t CareHomeAdmin.ZONES "Zone" %></th><th class="px-4 py-3">PIN</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <% loop $Rows %>
            <tr class="<% if not $Enabled %>opacity-60<% end_if %>">
                <td class="px-4 py-3"><span class="font-semibold">$Member.FirstName $Member.Surname</span><% if $Member.Email %><span class="block text-xs text-slate-500">$Member.Email</span><% end_if %></td>
                <td class="px-4 py-3">$RoleLabel</td>
                <td class="px-4 py-3 text-slate-700">$Areas</td>
                <td class="px-4 py-3 text-slate-700">$Zones</td>
                <td class="px-4 py-3"><% if $HasPin && $Enabled %><span class="ch-badge bg-emerald-100 text-emerald-800"><%t CareHomeAdmin.PIN_ON "aktivan" %></span><% else_if $HasPin %><span class="ch-badge bg-slate-200 text-slate-700"><%t CareHomeAdmin.PIN_OFF "isključen" %></span><% else %><span class="ch-badge bg-amber-100 text-amber-800"><%t CareHomeAdmin.PIN_NONE "nema" %></span><% end_if %></td>
                <td class="px-4 py-3 text-right"><% if $Editable %><a href="$EditLink" class="font-semibold text-brand-700 hover:underline"><%t CareHomeAdmin.EDIT "Uredi" %></a><% else %><span class="text-xs text-slate-500" title="<%t CareHomeAdmin.PROTECTED "Uređuje samo superadministrator u CMS-u" %>">CMS</span><% end_if %></td>
            </tr>
            <% end_loop %>
        </tbody>
    </table>
</div>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_WORKERS "Nema radnika." %></p>
<% end_if %>
