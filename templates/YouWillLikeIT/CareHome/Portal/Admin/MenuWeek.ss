<div class="mb-4 flex flex-wrap items-center gap-2">
    <h1 class="mr-auto text-2xl font-bold">$Section.Title</h1>
    <a href="$TagsLink" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.TAGS "Dijetetske oznake" %></a>
    <a href="$KitchenLink" target="_blank" rel="noopener" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.KITCHEN_PRINT "Kuhinja – štampa" %></a>
</div>
<div class="mb-4 flex flex-wrap items-center gap-2">
    <a href="$PrevLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.PREV_WEEK "Prethodna sedmica" %>">←</a>
    <span class="font-semibold">$WeekLabel</span>
    <a href="$NextLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.NEXT_WEEK "Sljedeća sedmica" %>">→</a>
    <a href="$TodayLink" class="text-sm font-semibold text-brand-700 hover:underline"><%t CareHomeAdmin.THIS_WEEK "Ova sedmica" %></a>
    <form method="post" action="$CopyAction" class="ml-auto">
        <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
        <button type="submit" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.COPY_WEEK "Kopiraj prethodnu sedmicu" %></button>
    </form>
</div>
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
    <% loop $Days %>
    <section class="ch-card p-3 <% if $IsToday %>ring-2 ring-brand-600<% end_if %>">
        <h2 class="mb-2 font-semibold capitalize">$Date.Format('EEEE, dd.MM.')</h2>
        <% loop $Meals %>
        <div class="mb-3 last:mb-0">
            <div class="mb-1 flex items-center">
                <h3 class="mr-auto text-xs font-bold uppercase tracking-wide text-slate-500">$Label</h3>
                <a href="$NewLink" class="text-xs font-semibold text-brand-700 hover:underline">+ <%t CareHomeAdmin.ADD "Dodaj" %></a>
            </div>
            <% if $Items %>
            <ul class="space-y-1">
                <% loop $Items %>
                <li><a href="$EditLink" class="block rounded-lg bg-slate-50 px-2 py-1.5 text-sm ring-1 ring-slate-200 hover:bg-white">
                    <span class="font-medium">$Item.OptionName</span>
                    <% if $Item.UnsuitableLabel %><span class="block text-xs text-amber-700"><%t CareHomeAdmin.NOT_FOR "nije za:" %> $Item.UnsuitableLabel</span><% end_if %>
                </a></li>
                <% end_loop %>
            </ul>
            <% else %>
            <p class="text-xs text-slate-400">—</p>
            <% end_if %>
        </div>
        <% end_loop %>
    </section>
    <% end_loop %>
</div>
