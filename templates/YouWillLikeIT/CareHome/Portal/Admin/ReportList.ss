<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
</div>
<form method="get" action="$SearchAction" class="mb-4 flex flex-wrap gap-2">
    <input type="search" name="q" value="$Query" class="ch-input min-w-0 flex-1 py-2" placeholder="<%t CareHomeAdmin.SEARCH_RESIDENT_NAME "Ime ili prezime" %>">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="all" value="1" class="h-4 w-4 accent-brand-700" <% if $ShowAll %>checked<% end_if %>> <%t CareHomeAdmin.INCL_INACTIVE "i neaktivni" %></label>
    <button type="submit" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.SEARCH "Traži" %></button>
</form>
<% if $Rows %>
<ul class="space-y-2">
    <% loop $Rows %>
    <li class="ch-card flex flex-wrap items-center gap-3 p-4">
        <div class="min-w-0 flex-1"><span class="font-semibold">$Patient.LastName $Patient.FirstName</span><span class="block text-xs text-slate-500">$Patient.BedTitle · $Patient.StatusLabel</span></div>
        <div class="flex flex-wrap gap-1"><% loop $Links %><a href="$Link" target="_blank" rel="noopener" class="ch-btn-ghost min-h-9 px-3 text-sm">$Label</a><% end_loop %></div>
        <form method="get" action="$CustomAction" target="_blank" class="flex flex-wrap items-center gap-1">
            <input type="date" name="from" value="$Top.DefaultFrom" class="ch-input w-auto py-1.5 text-sm" aria-label="<%t CareHomeAdmin.FROM "Od" %>">
            <input type="date" name="to" value="$Top.DefaultTo" class="ch-input w-auto py-1.5 text-sm" aria-label="<%t CareHomeAdmin.TO "Do" %>">
            <button type="submit" class="ch-btn-primary min-h-9 px-3 text-sm">PDF</button>
        </form>
    </li>
    <% end_loop %>
</ul>
<p class="mt-3 text-xs text-slate-500"><%t CareHomeAdmin.MAX_DAYS "Najduži period: {days} dana." days=$MaxDays %></p>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_RESULTS "Nema rezultata." %></p>
<% end_if %>
