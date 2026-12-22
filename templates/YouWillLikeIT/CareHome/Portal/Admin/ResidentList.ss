<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
    <a href="$NewLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.NEW_RESIDENT "Novi štićenik" %></a>
</div>
<div class="mb-4 flex flex-wrap items-center gap-2">
    <form method="get" action="$SearchAction" class="flex min-w-0 flex-1 gap-2">
        <% if $Status %><input type="hidden" name="status" value="$Status"><% end_if %>
        <input type="search" name="q" value="$Query" class="ch-input py-2" placeholder="<%t CareHomeAdmin.SEARCH_RESIDENT "Ime, prezime ili JMBG" %>">
        <button type="submit" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.SEARCH "Traži" %></button>
    </form>
    <div class="flex gap-1 rounded-xl bg-white p-1 ring-1 ring-slate-200">
        <% loop $Filters %><a href="$Link" class="rounded-lg px-3 py-1.5 text-sm font-semibold <% if $Active %>bg-brand-700 text-white<% else %>text-slate-600<% end_if %>">$Label</a><% end_loop %>
    </div>
</div>
<% if $Rows %>
<div class="ch-card overflow-x-auto">
    <table class="w-full min-w-[40rem] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3"><%t CareHomeAdmin.NAME "Štićenik" %></th><th class="px-4 py-3"><%t CareHomeAdmin.BED "Krevet" %></th><th class="px-4 py-3"><%t CareHomeAdmin.STATUS "Status" %></th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <% loop $Rows %>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3">
                    <a href="$Link" class="font-semibold text-slate-900 hover:underline">$Patient.LastName $Patient.FirstName</a>
                    <% if $HasAlerts %><span class="ch-badge ml-1 bg-rose-100 text-rose-700" title="<%t CareHomeAdmin.ALERTS "Alergije / dijagnoze" %>">!</span><% end_if %>
                    <% if $Patient.DateOfBirth %><span class="block text-xs text-slate-500">$Patient.DateOfBirth.Format('dd.MM.yyyy')</span><% end_if %>
                </td>
                <td class="px-4 py-3 text-slate-700">$Patient.BedTitle</td>
                <td class="px-4 py-3"><span class="ch-badge <% if $Patient.Status != 'Active' %>bg-slate-200 text-slate-700<% else_if $Patient.IsTemporarilyAbsent %>bg-amber-100 text-amber-800<% else %>bg-emerald-100 text-emerald-800<% end_if %>">$Patient.StatusLabel</span></td>
                <td class="px-4 py-3 text-right"><a href="$EditLink" class="font-semibold text-brand-700 hover:underline"><%t CareHomeAdmin.EDIT "Uredi" %></a></td>
            </tr>
            <% end_loop %>
        </tbody>
    </table>
</div>
<% include YouWillLikeIT\\CareHome\\Portal\\Admin\\Pagination List=$Rows %>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_RESULTS "Nema rezultata." %></p>
<% end_if %>
