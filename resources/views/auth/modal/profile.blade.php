@php
    $user = Auth::user()->load('roles');
@endphp

@php($forceProfileUpdate = $forceProfileUpdate ?? false)

<div id="edit-profile" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="editProfileLabel"
     aria-hidden="true"
     @if($forceProfileUpdate) data-bs-backdrop="static" data-bs-keyboard="false" @endif>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('account.profile.update', $user) }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title" id="editProfileLabel"><i class="bi bi-person-gear me-1"></i> Kemaskini Profil</h5>
                    @unless($forceProfileUpdate)
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    @endunless
                </div>

                <div class="modal-body">
                    @if($forceProfileUpdate)
                        <div class="alert alert-warning border small d-flex align-items-center gap-2 mb-4">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <span>Sila kemaskini <strong>No. Telefon</strong> anda untuk meneruskan penggunaan sistem. Ruangan ini wajib diisi.</span>
                        </div>
                    @else
                        <div class="alert alert-light border small d-flex align-items-center gap-2 mb-4">
                            <i class="bi bi-info-circle text-primary"></i>
                            <span>Hanya <strong>No. Telefon</strong> dan <strong>Alamat</strong> boleh dikemaskini. Maklumat lain diselaraskan secara automatik daripada Active Directory (AD).</span>
                        </div>
                    @endif

                    {{-- Avatar --}}
                    <div class="text-center mb-4">
                        <img class="rounded-circle mb-2" alt="{{ $user->name }}"
                             src="{{ $user->profile_picture }}" height="96" width="96"
                             style="object-fit:cover;border:3px solid var(--c-border)">
                        <div class="mx-auto" style="max-width:320px">
                            <input type="file" name="image" accept="image/*" class="form-control form-control-sm">
                            <small class="text-muted">Gambar profil (pilihan) — maks 256KB.</small>
                        </div>
                    </div>

                    <div class="row g-3">
                        {{-- Read-only (from AD) --}}
                        <div class="col-md-6">
                            <label class="form-label">Nama <span class="badge bg-light text-muted ms-1">AD</span></label>
                            <input type="text" class="form-control" value="{{ $user->name }}" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">E-mel <span class="badge bg-light text-muted ms-1">AD</span></label>
                            <input type="text" class="form-control" value="{{ $user->email }}" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Jawatan <span class="badge bg-light text-muted ms-1">AD</span></label>
                            <input type="text" class="form-control" value="{{ $user->designation ?: '-' }}" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Bahagian <span class="badge bg-light text-muted ms-1">AD</span></label>
                            <input type="text" class="form-control" value="{{ $user->ldap_bahagian ?: '-' }}" readonly disabled>
                        </div>

                        {{-- Editable --}}
                        <div class="col-md-6">
                            <label class="form-label">No. Telefon <span class="text-danger">*</span></label>
                            <input type="text" name="tel_no" required
                                   class="form-control @error('tel_no') is-invalid @enderror"
                                   value="{{ old('tel_no', $user->tel_no) }}" placeholder="Cth: 03-8000 0000">
                            @error('tel_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Peranan</label>
                            <div class="d-flex flex-wrap gap-1 align-items-center" style="min-height:38px">
                                @forelse ($user->roles as $role)
                                    <span class="badge rounded-pill" style="background:var(--c-primary-050);color:var(--c-primary-700)">{{ $role->desc }}</span>
                                @empty
                                    <span class="text-muted">-</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Alamat</label>
                            <textarea name="address" rows="3" class="form-control @error('address') is-invalid @enderror"
                                      placeholder="Alamat pejabat / surat-menyurat">{{ old('address', $user->address) }}</textarea>
                            @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    @unless($forceProfileUpdate)
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    @endunless
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Kemaskini</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($forceProfileUpdate)
    {{-- Force the profile modal open on load and keep it locked until the
         mandatory phone number is submitted. --}}
    <script>
        (function () {
            function openForcedProfile() {
                var el = document.getElementById("edit-profile");
                if (!el || typeof bootstrap === "undefined" || !bootstrap.Modal) return;

                var Modal = bootstrap.Modal;
                var opts = { backdrop: "static", keyboard: false };

                // getOrCreateInstance() hanya ada dari Bootstrap 5.0.0-beta3.
                // assets/libs/bootstrap/js/bootstrap.bundle.min.js ialah v5.0.0-beta1,
                // jadi kesan ciri dahulu dan jatuh balik kepada getInstance-atau-bina,
                // yang berkelakuan sama pada kedua-dua versi.
                var modal = typeof Modal.getOrCreateInstance === "function"
                    ? Modal.getOrCreateInstance(el, opts)
                    : (typeof Modal.getInstance === "function" && Modal.getInstance(el))
                        || new Modal(el, opts);

                // Bootstrap mengalihkan fokus ke dialog semasa animasi buka, jadi
                // fokus pada medan telefon hanya dituntut selepas modal siap dipapar.
                var tel = el.querySelector("input[name=tel_no]");
                if (tel) {
                    el.addEventListener("shown.bs.modal", function () {
                        tel.focus();
                    }, { once: true });
                }

                modal.show();
            }

            // Partial ini di-include sebelum layouts.script, jadi bootstrap belum
            // ditakrifkan pada masa parse; DOMContentLoaded berlaku selepas bundle
            // selesai dimuatkan.
            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", openForcedProfile);
            } else {
                openForcedProfile();
            }
        })();
    </script>
@endif
