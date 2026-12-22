<% include YouWillLikeIT\\CareHome\\PortalHead %>
<div class="lg:grid lg:grid-cols-[13rem_1fr] lg:gap-6">
    <nav class="ch-no-print mb-4 lg:mb-0" aria-label="<%t CareHomeAdmin.NAV "Administracija" %>">
        <a href="$AdminHomeLink" class="mb-2 hidden text-xs font-bold uppercase tracking-wide text-slate-500 lg:block"><%t CareHomeAdmin.NAV "Administracija" %></a>
        <div class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0">
            <% loop $AdminNav %>
            <a href="$Link" class="shrink-0 rounded-lg px-3 py-2 text-sm font-semibold <% if $Active %>bg-brand-700 text-white<% else %>bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50 lg:bg-transparent lg:ring-0<% end_if %>">$Title</a>
            <% end_loop %>
        </div>
    </nav>
    <div class="min-w-0">
        $Body
    </div>
</div>
<% include YouWillLikeIT\\CareHome\\PortalFoot %>
