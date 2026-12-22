<div class="mb-4 flex flex-wrap items-center gap-3">
    <% if $BackLink %><a href="$BackLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.BACK "Nazad" %>">←</a><% end_if %>
    <div class="min-w-0 flex-1">
        <h1 class="truncate text-2xl font-bold">$Heading</h1>
        <% if $Subheading %><p class="text-sm text-slate-600">$Subheading</p><% end_if %>
    </div>
    <% if $ExtraLink %><a href="$ExtraLink" target="_blank" rel="noopener" class="ch-btn-ghost min-h-10 text-sm">$ExtraLabel</a><% end_if %>
</div>
<% if $Intro %><p class="mb-4 rounded-xl bg-brand-50 p-3 text-sm text-brand-900 ring-1 ring-brand-100">$Intro</p><% end_if %>
<% with $Form %>
<form method="post" action="$Action" class="ch-card p-5" novalidate<% if $Multipart %> enctype="multipart/form-data"<% end_if %>>
    <input type="hidden" name="$Top.SecurityTokenName" value="$Top.SecurityTokenValue">
    <% if $FormError %><p role="alert" class="mb-4 rounded-xl bg-rose-50 p-3 font-medium text-rose-800 ring-1 ring-rose-200">$FormError</p><% end_if %>
    <% if $HasErrors && not $FormError %><p role="alert" class="mb-4 rounded-xl bg-rose-50 p-3 font-medium text-rose-800 ring-1 ring-rose-200"><%t CareHomeAdmin.FIX_ERRORS "Provjerite označena polja." %></p><% end_if %>
    <div class="grid gap-x-5 gap-y-4 md:grid-cols-2">
    <% loop $Fields %>
        <% if $IsHeading %>
        <div class="md:col-span-2 <% if not $IsFirst %>mt-3 border-t border-slate-100 pt-4<% end_if %>">
            <h2 class="text-sm font-bold uppercase tracking-wide text-slate-500">$Label</h2>
            <% if $Description %><p class="text-sm text-slate-500">$Description</p><% end_if %>
        </div>
        <% else %>
        <div class="<% if $Wide %>md:col-span-2<% end_if %>">
            <% if $IsCheckbox %>
            <label class="flex cursor-pointer items-start gap-3 pt-1" for="$ID">
                <input type="checkbox" id="$ID" name="$Name" value="1" class="mt-1 h-5 w-5 accent-brand-700" <% if $Checked %>checked<% end_if %>>
                <span><span class="font-medium">$Label</span><% if $Description %><span class="block text-sm text-slate-500">$Description</span><% end_if %></span>
            </label>
            <% else_if $IsCheckboxes %>
            <fieldset>
                <legend class="ch-label">$Label<% if $Required %> *<% end_if %></legend>
                <% if $Options %>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <% loop $Options %>
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg p-2 ring-1 ring-slate-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-600">
                        <input type="checkbox" name="{$Up.Name}[]" value="$Value" class="mt-0.5 h-4 w-4 accent-brand-700" <% if $Selected %>checked<% end_if %>>
                        <span class="text-sm">$Label</span>
                    </label>
                    <% end_loop %>
                </div>
                <% else %>
                <p class="text-sm text-slate-500">—</p>
                <% end_if %>
                <% if $Description %><p class="mt-1 text-sm text-slate-500">$Description</p><% end_if %>
            </fieldset>
            <% else %>
            <label class="ch-label" for="$ID">$Label<% if $Required %> *<% end_if %></label>
            <% if $IsTextarea %>
            <textarea id="$ID" name="$Name" rows="$Rows" class="ch-input <% if $Error %>ring-2 ring-rose-500<% end_if %>"<% if $Placeholder %> placeholder="$Placeholder"<% end_if %>>$Value</textarea>
            <% else_if $IsSelect %>
            <select id="$ID" name="$Name" class="ch-input <% if $Error %>ring-2 ring-rose-500<% end_if %>">
                <% if $EmptyOption %><option value="">$EmptyOption</option><% end_if %>
                <% loop $Options %><option value="$Value" <% if $Selected %>selected<% end_if %>>$Label</option><% end_loop %>
            </select>
            <% else_if $IsFile %>
            <input id="$ID" type="file" name="$Name" class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-700 file:px-4 file:py-2 file:font-semibold file:text-white"<% if $Accept %> accept="$Accept"<% end_if %>>
            <% else %>
            <input id="$ID" type="$InputType" name="$Name" value="$Value" class="ch-input <% if $Error %>ring-2 ring-rose-500<% end_if %>"<% if $Placeholder %> placeholder="$Placeholder"<% end_if %><% if $Step %> step="$Step"<% end_if %><% if $InputType == 'password' %> autocomplete="new-password"<% end_if %>>
            <% end_if %>
            <% if $Description %><p class="mt-1 text-sm text-slate-500">$Description</p><% end_if %>
            <% end_if %>
            <% if $Error %><p class="mt-1 text-sm font-semibold text-rose-700">$Error</p><% end_if %>
        </div>
        <% end_if %>
    <% end_loop %>
    </div>
    <div class="mt-6 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
        <button type="submit" class="ch-btn-primary">$SubmitLabel</button>
        <% if $CancelLink %><a href="$CancelLink" class="ch-btn-ghost"><%t CareHomeAdmin.CANCEL "Odustani" %></a><% end_if %>
    </div>
</form>
<% end_with %>
<% if $DeleteAction %>
<form method="post" action="$DeleteAction" class="mt-4 text-right" onsubmit="return confirm('<%t CareHomeAdmin.DELETE_CONFIRM "Obrisati trajno?" %>')">
    <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
    <% if $DeleteAllowed %>
    <button type="submit" class="text-sm font-semibold text-rose-700 underline underline-offset-4"><%t CareHomeAdmin.DELETE "Obriši" %></button>
    <% else %>
    <span class="text-sm text-slate-500"><%t CareHomeAdmin.DELETE_BLOCKED "Brisanje nije moguće dok postoje povezani zapisi." %></span>
    <% end_if %>
</form>
<% end_if %>
