<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
    <a href="$NewLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.NEW_TEMPLATE "Novi zadatak" %></a>
</div>
<% if $Rows %>
<div class="ch-card overflow-x-auto">
    <table class="w-full min-w-[40rem] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3"><%t CareHomeAdmin.TIME "Vrijeme" %></th><th class="px-4 py-3"><%t CareHomeAdmin.TASK "Zadatak" %></th><th class="px-4 py-3"><%t CareHomeAdmin.DAYS "Dani" %></th><th class="px-4 py-3"><%t CareHomeAdmin.RESIDENTS "Štićenika" %></th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <% loop $Rows %>
            <tr class="<% if not $Template.IsActive %>opacity-60<% end_if %>">
                <td class="px-4 py-3 font-bold">$Template.ScheduledTime.Format('HH:mm')</td>
                <td class="px-4 py-3"><span class="font-semibold">$Template.Title</span> <span class="ch-badge ml-1 bg-slate-100 text-slate-700">$Template.CategoryLabel</span><% if not $Template.IsActive %> <span class="ch-badge bg-slate-200 text-slate-700"><%t CareHomeAdmin.INACTIVE "neaktivan" %></span><% end_if %></td>
                <td class="px-4 py-3 text-slate-700">$Template.DaysLabel</td>
                <td class="px-4 py-3">$PatientCount</td>
                <td class="px-4 py-3 text-right"><a href="$EditLink" class="font-semibold text-brand-700 hover:underline"><%t CareHomeAdmin.EDIT "Uredi" %></a></td>
            </tr>
            <% end_loop %>
        </tbody>
    </table>
</div>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_TEMPLATES "Nema globalnih zadataka." %></p>
<% end_if %>
