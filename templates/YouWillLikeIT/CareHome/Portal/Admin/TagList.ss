<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="$BackLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.BACK "Nazad" %>">←</a>
    <h1 class="mr-auto text-2xl font-bold"><%t CareHomeAdmin.TAGS "Dijetetske oznake" %></h1>
    <a href="$NewLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.NEW_TAG "Nova oznaka" %></a>
</div>
<p class="mb-4 text-sm text-slate-600"><%t CareHomeAdmin.TAGS_INTRO "Opcionalno: ako štićenik ima oznaku, ne nude mu se jela označena kao neprikladna za nju. Bez oznaka nude se sva jela." %></p>
<% if $Rows %>
<ul class="ch-card divide-y divide-slate-100">
    <% loop $Rows %>
    <li class="flex items-center gap-3 px-4 py-3">
        <div class="min-w-0 flex-1"><a href="$EditLink" class="font-semibold hover:underline">$Tag.Title</a><% if $Tag.Description %><span class="block text-sm text-slate-500">$Tag.Description</span><% end_if %></div>
        <span class="text-sm text-slate-600">$PatientCount <%t CareHomeAdmin.RESIDENTS_SHORT "štić." %></span>
    </li>
    <% end_loop %>
</ul>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_TAGS "Nema oznaka." %></p>
<% end_if %>
