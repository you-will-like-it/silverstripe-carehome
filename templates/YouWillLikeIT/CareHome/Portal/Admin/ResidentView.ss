<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="$BackLink" class="ch-btn-ghost min-h-10 px-3" aria-label="<%t CareHomeAdmin.BACK "Nazad" %>">←</a>
    <% if $PhotoLink %><img src="$PhotoLink" alt="" class="h-14 w-14 rounded-xl object-cover ring-1 ring-slate-200"><% end_if %>
    <div class="min-w-0 flex-1">
        <h1 class="truncate text-2xl font-bold">$Patient.FirstName $Patient.LastName</h1>
        <p class="text-sm text-slate-600">$Patient.BedTitle · $Patient.StatusLabel</p>
    </div>
    <a href="$EditLink" class="ch-btn-primary min-h-10 text-sm"><%t CareHomeAdmin.EDIT_DATA "Uredi podatke" %></a>
</div>

<div class="grid gap-4 lg:grid-cols-3">
    <section class="ch-card p-4 lg:col-span-1">
        <h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500"><%t CareHomeAdmin.DATA "Podaci" %></h2>
        <dl class="space-y-2 text-sm">
            <% if $Patient.DateOfBirth %><div><dt class="text-slate-500"><%t CareHomeAdmin.DOB "Datum rođenja" %></dt><dd>$Patient.DateOfBirth.Format('dd.MM.yyyy')<% if $Patient.Age %> ($Patient.Age)<% end_if %></dd></div><% end_if %>
            <% if $Patient.JMBG %><div><dt class="text-slate-500">JMBG</dt><dd>$Patient.JMBG</dd></div><% end_if %>
            <% if $Patient.AdmissionDate %><div><dt class="text-slate-500"><%t CareHomeAdmin.ADMISSION "Prijem" %></dt><dd>$Patient.AdmissionDate.Format('dd.MM.yyyy')</dd></div><% end_if %>
            <% if $Patient.IsTemporarilyAbsent %><div><dt class="text-slate-500"><%t CareHomeAdmin.ABSENCE "Odsustvo" %></dt><dd class="font-semibold text-amber-700">$Patient.AbsenceNote</dd></div><% end_if %>
            <% if $Patient.ExitDate %><div><dt class="text-slate-500"><%t CareHomeAdmin.EXIT "Prestanak" %></dt><dd>$Patient.ExitDate.Format('dd.MM.yyyy') – $Patient.ExitReason</dd></div><% end_if %>
            <% if $Patient.MedicalAlerts %><div><dt class="text-slate-500"><%t CareHomeAdmin.ALERTS "Alergije / dijagnoze" %></dt><dd class="whitespace-pre-line font-medium text-rose-800">$Patient.MedicalAlerts</dd></div><% end_if %>
            <% if $Patient.DietaryTags || $Patient.DietaryRequirements %><div><dt class="text-slate-500"><%t CareHomeAdmin.DIET "Ishrana" %></dt><dd><% loop $Patient.DietaryTags %><span class="ch-badge mr-1 bg-amber-100 text-amber-900">$Title</span><% end_loop %> <span class="whitespace-pre-line">$Patient.DietaryRequirements</span></dd></div><% end_if %>
            <% if $Patient.EmergencyContactName %><div><dt class="text-slate-500"><%t CareHomeAdmin.EMERGENCY "Hitni kontakt" %></dt><dd>$Patient.EmergencyContactName<% if $Patient.EmergencyContactRelation %> ($Patient.EmergencyContactRelation)<% end_if %><br>$Patient.EmergencyContactPhone</dd></div><% end_if %>
        </dl>
        <% if $Reports %>
        <h2 class="mb-2 mt-5 text-sm font-bold uppercase tracking-wide text-slate-500"><%t CareHomeAdmin.REPORT "Ljekarski izvještaj" %></h2>
        <div class="flex flex-wrap gap-2">
            <% loop $Reports %><a href="$Link" target="_blank" rel="noopener" class="ch-btn-ghost min-h-10 text-sm">$Label</a><% end_loop %>
            <a href="$ReportFormLink" target="_blank" rel="noopener" class="ch-btn-ghost min-h-10 text-sm"><%t CareHomeAdmin.REPORT_CUSTOM "Period…" %></a>
        </div>
        <% end_if %>
    </section>

    <section id="therapy" class="ch-card scroll-mt-24 p-4 lg:col-span-2">
        <div class="mb-3 flex items-center gap-2">
            <h2 class="mr-auto text-sm font-bold uppercase tracking-wide text-slate-500"><%t CareHomeAdmin.THERAPY "Terapija i individualni zadaci" %></h2>
            <a href="$NewTherapyLink" class="ch-btn-primary min-h-10 text-sm">+ <%t CareHomeAdmin.ADD "Dodaj" %></a>
        </div>
        <% if $Therapy %>
        <ul class="divide-y divide-slate-100">
            <% loop $Therapy %>
            <li class="flex flex-wrap items-center gap-3 py-3 <% if $Ended %>opacity-60<% end_if %>">
                <span class="w-12 shrink-0 font-bold">$Template.ScheduledTime.Format('HH:mm')</span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">$Template.Title <span class="ch-badge ml-1 bg-slate-100 text-slate-700">$Template.CategoryLabel</span>
                        <% if $Ended %><span class="ch-badge ml-1 bg-slate-200 text-slate-700"><%t CareHomeAdmin.ENDED "završeno" %></span><% else_if $Future %><span class="ch-badge ml-1 bg-sky-100 text-sky-800"><%t CareHomeAdmin.FUTURE "od" %> $Template.StartDate.Format('dd.MM.')</span><% end_if %></p>
                    <% if $Template.TherapyLabel %><p class="text-sm text-violet-800">$Template.TherapyLabel</p><% end_if %>
                    <p class="text-xs text-slate-500">$Template.ScheduleLabel</p>
                </div>
                <a href="$EditLink" class="text-sm font-semibold text-brand-700 hover:underline"><%t CareHomeAdmin.EDIT "Uredi" %></a>
                <% if not $Ended %>
                <form method="post" action="$EndAction" onsubmit="return confirm('<%t CareHomeAdmin.END_CONFIRM "Završiti danas? Budući termini se uklanjaju." %>')">
                    <input type="hidden" name="$Top.SecurityTokenName" value="$Top.SecurityTokenValue">
                    <button type="submit" class="text-sm font-semibold text-rose-700 hover:underline"><%t CareHomeAdmin.END "Završi" %></button>
                </form>
                <% end_if %>
            </li>
            <% end_loop %>
        </ul>
        <% else %>
        <p class="text-sm text-slate-500"><%t CareHomeAdmin.NO_THERAPY "Nema individualnih zadataka." %></p>
        <% end_if %>
    </section>

    <section id="globals" class="ch-card scroll-mt-24 p-4 lg:col-span-2 lg:col-start-2">
        <h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500"><%t CareHomeAdmin.GLOBALS "Globalni zadaci" %></h2>
        <% if $Globals %>
        <form method="post" action="$GlobalsAction">
            <input type="hidden" name="$SecurityTokenName" value="$SecurityTokenValue">
            <div class="grid gap-2 sm:grid-cols-2">
                <% loop $Globals %>
                <label class="flex cursor-pointer items-start gap-2 rounded-lg p-2 ring-1 ring-slate-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-600 <% if not $Template.IsActive %>opacity-60<% end_if %>">
                    <input type="checkbox" name="Globals[]" value="$Template.ID" class="mt-0.5 h-4 w-4 accent-brand-700" <% if $Checked %>checked<% end_if %>>
                    <span class="text-sm"><span class="font-semibold">$Template.ScheduledTime.Format('HH:mm')</span> $Template.Title <span class="block text-xs text-slate-500">$Template.DaysLabel</span></span>
                </label>
                <% end_loop %>
            </div>
            <button type="submit" class="ch-btn-primary mt-3 min-h-10 text-sm"><%t CareHomeAdmin.SAVE "Sačuvaj" %></button>
        </form>
        <% else %>
        <p class="text-sm text-slate-500"><%t CareHomeAdmin.NO_GLOBALS "Nema globalnih zadataka." %></p>
        <% end_if %>
    </section>

    <% if $BedHistory %>
    <section class="ch-card p-4 lg:col-span-1 lg:col-start-1 lg:row-start-2">
        <h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500"><%t CareHomeAdmin.BED_HISTORY "Historija kreveta" %></h2>
        <ul class="space-y-2 text-sm">
            <% loop $BedHistory %><li><span class="font-medium">$Bed.FullTitle</span><span class="block text-xs text-slate-500">$StartedAt.Format('dd.MM.yyyy') – <% if $EndedAt %>$EndedAt.Format('dd.MM.yyyy')<% else %>…<% end_if %></span></li><% end_loop %>
        </ul>
    </section>
    <% end_if %>
</div>
