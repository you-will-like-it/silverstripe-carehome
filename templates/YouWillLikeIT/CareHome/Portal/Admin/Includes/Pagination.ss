<% if $List.MoreThanOnePage %>
<nav class="mt-4 flex items-center justify-between text-sm" aria-label="<%t CareHomeAdmin.PAGES "Stranice" %>">
    <% if $List.NotFirstPage %><a href="$List.PrevLink" class="ch-btn-ghost min-h-10">← <%t CareHomeAdmin.PREV "Prethodna" %></a><% else %><span></span><% end_if %>
    <span class="text-slate-600">$List.CurrentPage / $List.TotalPages</span>
    <% if $List.NotLastPage %><a href="$List.NextLink" class="ch-btn-ghost min-h-10"><%t CareHomeAdmin.NEXT "Sljedeća" %> →</a><% else %><span></span><% end_if %>
</nav>
<% end_if %>
