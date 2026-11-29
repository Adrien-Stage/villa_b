@php
    $edition = isset($employe);
@endphp

<div class="space-y-6">
    <section class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-heading text-base font-semibold text-primary">Identité &amp; matricule</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="matricule" class="mb-1 block text-xs font-semibold text-primary/70">
                    Matricule unique *
                </label>
                <input id="matricule" type="text" name="matricule"
                       value="{{ old('matricule', $edition ? $employe->matricule : $suggestedMatricule) }}"
                       required maxlength="40"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="last_name" class="mb-1 block text-xs font-semibold text-primary/70">Nom *</label>
                <input id="last_name" type="text" name="last_name"
                       value="{{ old('last_name', $edition ? $employe->last_name : '') }}"
                       required maxlength="100"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="first_name" class="mb-1 block text-xs font-semibold text-primary/70">Prénom(s) *</label>
                <input id="first_name" type="text" name="first_name"
                       value="{{ old('first_name', $edition ? $employe->first_name : '') }}"
                       required maxlength="100"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="gender" class="mb-1 block text-xs font-semibold text-primary/70">Genre</label>
                <select id="gender" name="gender"
                        class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
                    <option value="">Non précisé</option>
                    @foreach(\App\Models\HrEmployee::GENRES as $cle => $libelle)
                        <option value="{{ $cle }}" @selected(old('gender', $edition ? $employe->gender : '') === $cle)>
                            {{ $libelle }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="birth_date" class="mb-1 block text-xs font-semibold text-primary/70">Date de naissance</label>
                <input id="birth_date" type="date" name="birth_date"
                       value="{{ old('birth_date', $edition ? $employe->birth_date?->toDateString() : '') }}"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="birth_place" class="mb-1 block text-xs font-semibold text-primary/70">Lieu de naissance</label>
                <input id="birth_place" type="text" name="birth_place"
                       value="{{ old('birth_place', $edition ? $employe->birth_place : '') }}"
                       maxlength="120"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="nationality" class="mb-1 block text-xs font-semibold text-primary/70">Nationalité</label>
                <input id="nationality" type="text" name="nationality"
                       value="{{ old('nationality', $edition ? $employe->nationality : '') }}"
                       maxlength="80"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="national_id_number" class="mb-1 block text-xs font-semibold text-primary/70">N° CNI / Passeport</label>
                <input id="national_id_number" type="text" name="national_id_number"
                       value="{{ old('national_id_number', $edition ? $employe->national_id_number : '') }}"
                       maxlength="80"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="cnps_number" class="mb-1 block text-xs font-semibold text-primary/70">N° Immatriculation CNPS</label>
                <input id="cnps_number" type="text" name="cnps_number"
                       value="{{ old('cnps_number', $edition ? $employe->cnps_number : '') }}"
                       maxlength="80"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-heading text-base font-semibold text-primary">Affectation, poste &amp; compte Wetchah</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="job_title" class="mb-1 block text-xs font-semibold text-primary/70">Poste / Fonction *</label>
                <input id="job_title" type="text" name="job_title"
                       value="{{ old('job_title', $edition ? $employe->job_title : '') }}"
                       required maxlength="120"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="department_id" class="mb-1 block text-xs font-semibold text-primary/70">Service / Département</label>
                <select id="department_id" name="department_id"
                        class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
                    <option value="">Aucun service</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}"
                            @selected((string) old('department_id', $edition ? $employe->department_id : '') === (string) $dept->id)>
                            {{ $dept->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="work_regime_id" class="mb-1 block text-xs font-semibold text-primary/70">Régime horaire</label>
                <select id="work_regime_id" name="work_regime_id"
                        class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
                    <option value="">Régime du service par défaut</option>
                    @foreach($workRegimes as $regime)
                        <option value="{{ $regime->id }}"
                            @selected((string) old('work_regime_id', $edition ? $employe->work_regime_id : '') === (string) $regime->id)>
                            {{ $regime->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="hired_at" class="mb-1 block text-xs font-semibold text-primary/70">Date d'embauche</label>
                <input id="hired_at" type="date" name="hired_at"
                       value="{{ old('hired_at', $edition ? $employe->hired_at?->toDateString() : now()->toDateString()) }}"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="status" class="mb-1 block text-xs font-semibold text-primary/70">Statut actuel</label>
                <select id="status" name="status"
                        class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
                    @foreach(\App\Models\HrEmployee::STATUTS as $cle => $libelle)
                        <option value="{{ $cle }}"
                            @selected(old('status', $edition ? $employe->status : \App\Models\HrEmployee::STATUT_ACTIF) === $cle)>
                            {{ $libelle }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="user_id" class="mb-1 block text-xs font-semibold text-primary/70">
                    Compte Wetchah (facultatif)
                </label>
                <select id="user_id" name="user_id"
                        class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
                    <option value="">Salarié sans compte Wetchah</option>
                    @foreach($availableUsers as $compte)
                        <option value="{{ $compte->id }}"
                            @selected((string) old('user_id', $edition ? $employe->user_id : '') === (string) $compte->id)>
                            {{ $compte->name }} ({{ $compte->email }})
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-primary/50">Laisser vide si le salarié n'utilise pas le logiciel.</p>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-heading text-base font-semibold text-primary">Coordonnées &amp; contact d'urgence</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="phone" class="mb-1 block text-xs font-semibold text-primary/70">Téléphone</label>
                <input id="phone" type="text" name="phone"
                       value="{{ old('phone', $edition ? $employe->phone : '') }}"
                       maxlength="40"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="personal_email" class="mb-1 block text-xs font-semibold text-primary/70">Email personnel</label>
                <input id="personal_email" type="email" name="personal_email"
                       value="{{ old('personal_email', $edition ? $employe->personal_email : '') }}"
                       maxlength="150"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="address" class="mb-1 block text-xs font-semibold text-primary/70">Adresse / Quartier</label>
                <input id="address" type="text" name="address"
                       value="{{ old('address', $edition ? $employe->address : '') }}"
                       maxlength="255"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="emergency_contact_name" class="mb-1 block text-xs font-semibold text-primary/70">Personne à prévenir</label>
                <input id="emergency_contact_name" type="text" name="emergency_contact_name"
                       value="{{ old('emergency_contact_name', $edition ? $employe->emergency_contact_name : '') }}"
                       maxlength="120"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
            <div>
                <label for="emergency_contact_phone" class="mb-1 block text-xs font-semibold text-primary/70">Téléphone d'urgence</label>
                <input id="emergency_contact_phone" type="text" name="emergency_contact_phone"
                       value="{{ old('emergency_contact_phone', $edition ? $employe->emergency_contact_phone : '') }}"
                       maxlength="40"
                       class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">
            </div>
        </div>
        <div class="mt-4">
            <label for="notes" class="mb-1 block text-xs font-semibold text-primary/70">Notes internes RH</label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000"
                      class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-secondary">{{ old('notes', $edition ? $employe->notes : '') }}</textarea>
        </div>
    </section>

    @if($edition)
        <section class="rounded-xl border border-amber-200 bg-amber-50/50 p-5">
            <h2 class="mb-3 font-heading text-sm font-semibold text-amber-900">Traçabilité du changement</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="effective_at" class="mb-1 block text-xs font-semibold text-amber-900/80">Date d'effet</label>
                    <input id="effective_at" type="date" name="effective_at"
                           value="{{ old('effective_at', now()->toDateString()) }}"
                           class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm text-primary outline-none">
                </div>
                <div>
                    <label for="change_reason" class="mb-1 block text-xs font-semibold text-amber-900/80">Motif (optionnel)</label>
                    <input id="change_reason" type="text" name="change_reason" value="{{ old('change_reason') }}"
                           placeholder="Ex : promotion, mutation de service, mise à jour pièce…" maxlength="255"
                           class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm text-primary outline-none">
                </div>
            </div>
        </section>
    @endif
</div>
