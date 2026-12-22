<div class="mb-4 flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
    <a href="$NewZoneLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.NEW_ZONE "Nova zgrada / zona" %></a>
</div>
<% if $Zones %>
<div class="space-y-3">
    <% loop $Zones %>
    <section class="ch-card p-4" style="margin-left: {$Indent}rem">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="mr-auto text-lg font-semibold">$Zone.Title <% if $Zone.Description %><span class="text-sm font-normal text-slate-500">· $Zone.Description</span><% end_if %></h2>
            <a href="$NewChildLink" class="text-sm font-semibold text-brand-700 hover:underline">+ <%t CareHomeAdmin.SUBZONE "Podzona" %></a>
            <a href="$NewRoomLink" class="text-sm font-semibold text-brand-700 hover:underline">+ <%t CareHomeAdmin.ROOM "Soba" %></a>
            <a href="$QrLink" target="_blank" rel="noopener" class="text-sm font-semibold text-slate-600 hover:underline">QR</a>
            <a href="$EditLink" class="text-sm font-semibold text-slate-600 hover:underline"><%t CareHomeAdmin.EDIT "Uredi" %></a>
        </div>
        <% if $Rooms %>
        <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            <% loop $Rooms %>
            <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                <div class="mb-2 flex items-center gap-2">
                    <a href="$EditLink" class="mr-auto font-semibold hover:underline">$Room.Title<% if $Room.FloorInfo %> <span class="text-xs font-normal text-slate-500">$Room.FloorInfo</span><% end_if %></a>
                    <a href="$QrLink" target="_blank" rel="noopener" class="text-xs font-semibold text-slate-600 hover:underline">QR</a>
                    <a href="$NewBedLink" class="text-xs font-semibold text-brand-700 hover:underline">+ <%t CareHomeAdmin.BED "Krevet" %></a>
                </div>
                <ul class="space-y-1">
                    <% loop $Beds %>
                    <li class="flex items-center gap-2 text-sm">
                        <span class="h-2 w-2 shrink-0 rounded-full <% if $Patient %>bg-rose-500<% else %>bg-emerald-500<% end_if %>"></span>
                        <a href="$EditLink" class="min-w-0 flex-1 truncate hover:underline">$Bed.BedLabel</a>
                        <span class="truncate text-xs text-slate-500"><% if $Patient %>$Patient.FirstName $Patient.LastName<% else %><%t CareHomeAdmin.FREE "slobodan" %><% end_if %></span>
                    </li>
                    <% end_loop %>
                    <% if not $Beds %><li class="text-xs text-slate-500"><%t CareHomeAdmin.NO_BEDS "Nema kreveta." %></li><% end_if %>
                </ul>
            </div>
            <% end_loop %>
        </div>
        <% end_if %>
    </section>
    <% end_loop %>
</div>
<% else %>
<p class="ch-card p-6 text-slate-600"><%t CareHomeAdmin.NO_ZONES "Još nema zgrada ni zona. Počnite sa „Nova zgrada / zona“." %></p>
<% end_if %>
