<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\StaffAccountController;
use App\Http\Controllers\Admin\AcademicStructureController;
use App\Http\Controllers\Admin\PersonnelController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentRegistrationApprovalController;
use App\Http\Controllers\Admin\ViolationCatalogController;
use App\Http\Controllers\Admin\StoryIdentitySettingController;
use App\Http\Controllers\Admin\StoryIdentityDisclosureRequestController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\StudentRegistrationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\StudentDisciplineController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\FormalComplaintController;
use App\Http\Controllers\StoryConversationController;
use App\Http\Controllers\AntiBullyingEducationController;
use Illuminate\Support\Facades\Route;

Route::get('/verifikasi/laporan/{hash}', [ReportController::class, 'verify'])->middleware('signed')->where('hash', '[a-f0-9]{64}')->name('reports.verify');
Route::get('/v/{hash}', [ReportController::class, 'verifyPublic'])->where('hash', '[a-f0-9]{64}')->name('reports.verify.public');

Route::view('/', 'public.landing')->name('home');
Route::view('/tentang', 'public.about')->name('about');
Route::view('/panduan', 'public.guide')->name('guide');

Route::middleware('guest')->group(function () {
    Route::get('/daftar-murid', [StudentRegistrationController::class, 'create'])->name('student.register');
    Route::post('/daftar-murid', [StudentRegistrationController::class, 'store'])->middleware('throttle:5,1')->name('student.register.store');
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    // Limit repeated credential attempts to reduce automated password guessing.
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
});

Route::middleware(['auth', 'password.changed'])->group(function () {

    Route::get('/change-password', [PasswordChangeController::class, 'create'])
        ->name('password.change');

    Route::post('/change-password', [PasswordChangeController::class, 'store'])
        ->name('password.change.store');

    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');

    // Shared account pages also pass through role authorization so pending,
    // inactive, and non-active Guru BK accounts cannot access profile/notifications.
    Route::middleware('role:admin,guru_bk,student,principal,anti_bullying')->group(function () {
        Route::get('/profil', [ProfileController::class, 'show'])->name('profile.show');
        Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifikasi/{notification}/baca', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    });

    Route::get('/dashboard', [DashboardController::class, 'redirectByRole'])
        ->name('dashboard');

    Route::middleware('role:admin,guru_bk')->group(function () {
        Route::get('/pembinaan/pelanggaran', [StudentDisciplineController::class, 'index'])->name('staff.discipline.index');
        Route::get('/pembinaan/pelanggaran/{student}', [StudentDisciplineController::class, 'show'])->whereNumber('student')->name('staff.discipline.show');
        Route::post('/pembinaan/pelanggaran/{student}/pemanggilan-orang-tua', [StudentDisciplineController::class, 'storeParentSummons'])->whereNumber('student')->name('staff.discipline.parent-summons.store');
        Route::get('/pembinaan/pelanggaran/{student}/laporan-merah', [StudentDisciplineController::class, 'downloadRedCategoryReport'])->whereNumber('student')->name('staff.discipline.red-report');
        Route::post('/pembinaan/pelanggaran/{student}', [StudentDisciplineController::class, 'storeViolation'])->whereNumber('student')->name('staff.discipline.violations.store');
        Route::patch('/pembinaan/pelanggaran/{student}/{violation}/verifikasi', [StudentDisciplineController::class, 'verifyViolation'])->whereNumber('student')->whereNumber('violation')->name('staff.discipline.violations.verify');
        Route::patch('/pembinaan/pelanggaran/{student}/catatan/{violation}/batalkan', [StudentDisciplineController::class, 'revokeViolation'])->whereNumber('student')->whereNumber('violation')->name('staff.discipline.violations.revoke');
        Route::post('/pembinaan/pelanggaran/{student}/skorsing', [StudentDisciplineController::class, 'storeSuspension'])->whereNumber('student')->name('staff.discipline.suspensions.store');
        Route::patch('/pembinaan/pelanggaran/{student}/skorsing/{suspension}/batalkan', [StudentDisciplineController::class, 'cancelSuspension'])->whereNumber('student')->whereNumber('suspension')->name('staff.discipline.suspensions.cancel');
        Route::patch('/pembinaan/skorsing/{suspension}/tugas/{task}/periksa', [StudentDisciplineController::class, 'reviewTask'])->whereNumber('suspension')->whereNumber('task')->name('staff.discipline.tasks.review');
        Route::get('/admin/students', [StudentController::class, 'index'])
            ->name('admin.students.index');
        Route::get('/admin/students/{student}/edit', [StudentController::class, 'edit'])
            ->whereNumber('student')->name('admin.students.edit');
        Route::put('/admin/students/{student}', [StudentController::class, 'update'])
            ->whereNumber('student')->name('admin.students.update');
        Route::get('/admin/students/{student}/placement', [StudentController::class, 'placementForm'])
            ->whereNumber('student')->name('admin.students.placement');
        Route::post('/admin/students/{student}/placement', [StudentController::class, 'storePlacement'])
            ->whereNumber('student')->name('admin.students.placement.store');
        Route::post('/admin/students/{student}/alumni', [StudentController::class, 'markAsAlumni'])
            ->whereNumber('student')->name('admin.students.alumni');
        Route::get('/admin/students/create', [StudentController::class, 'create'])
            ->name('admin.students.create');
        Route::post('/admin/students', [StudentController::class, 'store'])
            ->name('admin.students.store');
        Route::patch('/admin/students/{student}/placement/{history}/reason', [StudentController::class, 'updatePlacementReason'])
            ->whereNumber('student')->whereNumber('history')->name('admin.students.placement.reason');
        Route::get('/admin/students/import', [StudentController::class, 'importForm'])
            ->name('admin.students.import');
        Route::get('/admin/students/import/template', [StudentController::class, 'downloadTemplate'])
            ->name('admin.students.import.template');
        Route::post('/admin/students/import/preview', [StudentController::class, 'previewImport'])
            ->name('admin.students.import.preview');
        Route::post('/admin/students/import/confirm', [StudentController::class, 'confirmImport'])
            ->name('admin.students.import.confirm');
        Route::get('/admin/students/import/credentials', [StudentController::class, 'credentials'])
            ->name('admin.students.import.credentials');
    });

    Route::middleware('role:guru_bk,principal')->group(function () {
        Route::post('/laporan-resmi/{officialReport}/setujui', [\App\Http\Controllers\ReportApprovalController::class, 'approve'])
            ->whereNumber('officialReport')->middleware('throttle:10,1')->name('reports.approvals.store');
    });

    Route::middleware('role:admin,guru_bk')->group(function () {
        Route::get('/admin/laporan', [ReportController::class, 'index'])->name('admin.reports.index');
        Route::get('/admin/laporan/cetak', [ReportController::class, 'print'])->name('admin.reports.print');
        Route::get('/admin/laporan/ekspor', [ReportController::class, 'export'])->name('admin.reports.export');
    });

    Route::middleware('role:principal')->group(function () {
        Route::get('/laporan-resmi/persetujuan', [ReportController::class, 'approvalIndex'])->name('reports.approvals.index');
    });

    Route::middleware('role:admin,guru_bk,principal')->group(function () {
        Route::get('/admin/laporan/{officialReport}/pdf', [ReportController::class, 'downloadOfficial'])
            ->whereNumber('officialReport')->name('admin.reports.download');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/katalog-pelanggaran', [ViolationCatalogController::class, 'index'])->name('admin.violation-catalog.index');
        Route::post('/admin/katalog-pelanggaran', [ViolationCatalogController::class, 'store'])->name('admin.violation-catalog.store');
        Route::patch('/admin/katalog-pelanggaran/{catalog}', [ViolationCatalogController::class, 'update'])->whereNumber('catalog')->name('admin.violation-catalog.update');
        Route::patch('/admin/katalog-pelanggaran/{catalog}/status', [ViolationCatalogController::class, 'toggle'])->whereNumber('catalog')->name('admin.violation-catalog.toggle');
        Route::get('/admin/pendaftaran-murid', [StudentRegistrationApprovalController::class, 'index'])->name('admin.students.pending-registrations');
        Route::post('/admin/pendaftaran-murid/{student}/setujui', [StudentRegistrationApprovalController::class, 'approve'])->whereNumber('student')->middleware('throttle:20,1')->name('admin.students.registrations.approve');
        Route::post('/admin/pendaftaran-murid/{student}/tolak', [StudentRegistrationApprovalController::class, 'reject'])->whereNumber('student')->middleware('throttle:20,1')->name('admin.students.registrations.reject');

        Route::get('/admin/audit-logs', [AuditLogController::class, 'index'])->name('admin.audit-logs.index');
        Route::get('/admin/pengaturan/kode-identitas-anonim', [StoryIdentitySettingController::class, 'edit'])->name('admin.story-identity-settings.edit');
        Route::get('/admin/permohonan-identitas-anonim', [StoryIdentityDisclosureRequestController::class, 'index'])->name('admin.stories.identity-requests.index');
        Route::get('/admin/permohonan-identitas-anonim/{identityRequest}', [StoryIdentityDisclosureRequestController::class, 'show'])->whereNumber('identityRequest')->name('admin.stories.identity-requests.show');
        Route::get('/admin/permohonan-identitas-anonim/{identityRequest}/dokumen', [StoryIdentityDisclosureRequestController::class, 'document'])->whereNumber('identityRequest')->name('admin.stories.identity-requests.document');
        Route::patch('/admin/permohonan-identitas-anonim/{identityRequest}', [StoryIdentityDisclosureRequestController::class, 'review'])->whereNumber('identityRequest')->name('admin.stories.identity-requests.review');
        Route::put('/admin/pengaturan/kode-identitas-anonim', [StoryIdentitySettingController::class, 'update'])->name('admin.story-identity-settings.update');
        Route::get('/admin/edukasi-anti-bullying', [AntiBullyingEducationController::class, 'adminIndex'])->name('admin.anti-bullying-education.index');
        Route::get('/admin/edukasi-anti-bullying/hasil-deklarasi', [AntiBullyingEducationController::class, 'declarationResults'])->name('admin.anti-bullying-education.declaration-results');
        Route::post('/admin/edukasi-anti-bullying/deklarasi/versi', [AntiBullyingEducationController::class, 'storeDeclarationDraft'])->name('admin.anti-bullying-education.declaration-version.store');
        Route::patch('/admin/edukasi-anti-bullying/deklarasi/versi/{version}/terbitkan', [AntiBullyingEducationController::class, 'publishDeclarationVersion'])->whereNumber('version')->name('admin.anti-bullying-education.declaration-version.publish');
        Route::get('/admin/edukasi-anti-bullying/tambah', [AntiBullyingEducationController::class, 'create'])->name('admin.anti-bullying-education.create');
        Route::post('/admin/edukasi-anti-bullying', [AntiBullyingEducationController::class, 'store'])->name('admin.anti-bullying-education.store');
        Route::get('/admin/edukasi-anti-bullying/{lesson}/edit', [AntiBullyingEducationController::class, 'edit'])->whereNumber('lesson')->name('admin.anti-bullying-education.edit');
        Route::put('/admin/edukasi-anti-bullying/{lesson}', [AntiBullyingEducationController::class, 'update'])->whereNumber('lesson')->name('admin.anti-bullying-education.update');
        Route::patch('/admin/edukasi-anti-bullying/{lesson}/status', [AntiBullyingEducationController::class, 'toggleStatus'])->whereNumber('lesson')->name('admin.anti-bullying-education.status');

        Route::get('/admin/pemantauan-pengaduan', [FormalComplaintController::class, 'adminMonitoringIndex'])->name('admin.complaints.monitoring');
        Route::get('/admin/konsultasi', [ConsultationController::class, 'adminIndex'])->name('admin.consultations.index');
        Route::post('/admin/konsultasi/{consultation}/tanggapan-pengganti', [ConsultationController::class, 'adminSubstituteRespond'])->whereNumber('consultation')->name('admin.consultations.substitute-respond');
        Route::get('/admin/pengaduan', [FormalComplaintController::class, 'adminIndex'])->name('admin.complaints.index');
        Route::get('/admin/pengaduan/{complaint}/bukti', [FormalComplaintController::class, 'downloadEvidence'])->whereNumber('complaint')->name('admin.complaints.evidence');
        Route::get('/admin/pengaduan/{complaint}/arsip', [FormalComplaintController::class, 'downloadCaseArchive'])->whereNumber('complaint')->name('admin.complaints.archive');
        Route::get('/admin/pengaduan/{complaint}', [FormalComplaintController::class, 'counselorShow'])->whereNumber('complaint')->name('admin.complaints.show');
        Route::patch('/admin/pengaduan/{complaint}', [FormalComplaintController::class, 'counselorUpdate'])->whereNumber('complaint')->name('admin.complaints.update');
        Route::post('/admin/pengaduan/{complaint}/pesan', [FormalComplaintController::class, 'counselorReply'])->whereNumber('complaint')->middleware('throttle:10,1')->name('admin.complaints.reply');
        Route::post('/admin/pengaduan/{complaint}/eskalasi', [FormalComplaintController::class, 'counselorEscalate'])->whereNumber('complaint')->name('admin.complaints.escalate');
        Route::get('/admin/ruang-cerita/anonim', [StoryConversationController::class, 'adminAnonymousIndex'])->name('admin.stories.anonymous.index');
        Route::get('/admin/ruang-cerita/anonim/unduh', [StoryConversationController::class, 'downloadAnonymousData'])->middleware('throttle:5,1')->name('admin.stories.anonymous.download');
        Route::get('/admin/ruang-cerita/anonim/unduh-investigasi', [StoryConversationController::class, 'downloadAnonymousInvestigationData'])->middleware('throttle:3,1')->name('admin.stories.anonymous.investigation-download');
        Route::get('/admin/ruang-cerita/{conversation}/permohonan-identitas', [StoryIdentityDisclosureRequestController::class, 'create'])->whereNumber('conversation')->name('admin.stories.identity-requests.create');
        Route::post('/admin/ruang-cerita/{conversation}/permohonan-identitas', [StoryIdentityDisclosureRequestController::class, 'store'])->whereNumber('conversation')->name('admin.stories.identity-requests.store');
        Route::get('/admin/ruang-cerita/{conversation}', [StoryConversationController::class, 'adminShow'])->whereNumber('conversation')->name('admin.stories.show');
        Route::post('/admin/ruang-cerita/{conversation}/identitas', [StoryConversationController::class, 'revealAnonymousIdentity'])->whereNumber('conversation')->name('admin.stories.identity.reveal');
        Route::post('/admin/ruang-cerita/{conversation}/pesan-pengganti', [StoryConversationController::class, 'adminSubstituteReply'])->whereNumber('conversation')->name('admin.stories.substitute-reply');
        Route::post('/admin/ruang-cerita/{conversation}/tutup-pengganti', [StoryConversationController::class, 'adminSubstituteClose'])->whereNumber('conversation')->name('admin.stories.substitute-close');
        Route::get('/admin/personnel', [PersonnelController::class, 'index'])
            ->name('admin.personnel.index');
        Route::patch('/admin/personnel/{user}/profile', [PersonnelController::class, 'updateProfile'])
            ->whereNumber('user')->name('admin.personnel.profile.update');
        Route::post('/admin/personnel/positions', [PersonnelController::class, 'storePosition'])
            ->name('admin.personnel.positions.store');
        Route::patch('/admin/personnel/positions/{position}/deactivate', [PersonnelController::class, 'deactivatePosition'])
            ->whereNumber('position')->name('admin.personnel.positions.deactivate');
        Route::post('/admin/personnel/assignments', [PersonnelController::class, 'storeAssignment'])
            ->name('admin.personnel.assignments.store');
        Route::patch('/admin/personnel/assignments/{assignment}/end', [PersonnelController::class, 'endAssignment'])
            ->whereNumber('assignment')->name('admin.personnel.assignments.end');

        Route::get('/admin/academic-structure', [AcademicStructureController::class, 'index'])
            ->name('admin.academic-structure.index');
        Route::post('/admin/academic-years', [AcademicStructureController::class, 'storeYear'])
            ->name('admin.academic-years.store');
        Route::patch('/admin/academic-years/{academicYear}/activate', [AcademicStructureController::class, 'activateYear'])
            ->whereNumber('academicYear')->name('admin.academic-years.activate');
        Route::post('/admin/classes', [AcademicStructureController::class, 'storeClass'])
            ->name('admin.classes.store');
        Route::put('/admin/classes/{schoolClass}', [AcademicStructureController::class, 'updateClass'])
            ->whereNumber('schoolClass')->name('admin.classes.update');
        Route::patch('/admin/classes/{schoolClass}/status', [AcademicStructureController::class, 'toggleClassStatus'])
            ->whereNumber('schoolClass')->name('admin.classes.status');

        Route::get('/admin/staff-accounts', [StaffAccountController::class, 'index'])
            ->name('admin.staff-accounts.index');
        Route::get('/admin/staff-accounts/create', [StaffAccountController::class, 'create'])
            ->name('admin.staff-accounts.create');
        Route::post('/admin/staff-accounts', [StaffAccountController::class, 'store'])
            ->name('admin.staff-accounts.store');
        Route::get('/admin/staff-accounts/{user}/edit', [StaffAccountController::class, 'edit'])
            ->whereNumber('user')->name('admin.staff-accounts.edit');
        Route::put('/admin/staff-accounts/{user}', [StaffAccountController::class, 'update'])
            ->whereNumber('user')->name('admin.staff-accounts.update');
        Route::patch('/admin/staff-accounts/{user}/status', [StaffAccountController::class, 'toggleStatus'])
            ->whereNumber('user')->name('admin.staff-accounts.status');

        Route::get('/admin/dashboard', [DashboardController::class, 'admin'])
            ->name('admin.dashboard');
    });

    Route::middleware('role:guru_bk')->group(function () {
        Route::get('/guru-bk/edukasi-anti-bullying', [AntiBullyingEducationController::class, 'adminIndex'])->name('guru-bk.anti-bullying-education.index');
        Route::get('/guru-bk/edukasi-anti-bullying/hasil-deklarasi', [AntiBullyingEducationController::class, 'declarationResults'])->name('guru-bk.anti-bullying-education.declaration-results');
        Route::post('/guru-bk/edukasi-anti-bullying/deklarasi/versi', [AntiBullyingEducationController::class, 'storeDeclarationDraft'])->name('guru-bk.anti-bullying-education.declaration-version.store');
        Route::patch('/guru-bk/edukasi-anti-bullying/deklarasi/versi/{version}/terbitkan', [AntiBullyingEducationController::class, 'publishDeclarationVersion'])->whereNumber('version')->name('guru-bk.anti-bullying-education.declaration-version.publish');
        Route::get('/guru-bk/edukasi-anti-bullying/tambah', [AntiBullyingEducationController::class, 'create'])->name('guru-bk.anti-bullying-education.create');
        Route::post('/guru-bk/edukasi-anti-bullying', [AntiBullyingEducationController::class, 'store'])->name('guru-bk.anti-bullying-education.store');
        Route::get('/guru-bk/edukasi-anti-bullying/{lesson}/edit', [AntiBullyingEducationController::class, 'edit'])->whereNumber('lesson')->name('guru-bk.anti-bullying-education.edit');
        Route::put('/guru-bk/edukasi-anti-bullying/{lesson}', [AntiBullyingEducationController::class, 'update'])->whereNumber('lesson')->name('guru-bk.anti-bullying-education.update');
        Route::patch('/guru-bk/edukasi-anti-bullying/{lesson}/status', [AntiBullyingEducationController::class, 'toggleStatus'])->whereNumber('lesson')->name('guru-bk.anti-bullying-education.status');

        Route::get('/guru-bk/pengaduan', [FormalComplaintController::class, 'counselorIndex'])->name('guru-bk.complaints.index');
        Route::get('/guru-bk/pengaduan/{complaint}/bukti', [FormalComplaintController::class, 'downloadEvidence'])->whereNumber('complaint')->name('guru-bk.complaints.evidence');
        Route::get('/guru-bk/pengaduan/{complaint}/arsip', [FormalComplaintController::class, 'downloadCaseArchive'])->whereNumber('complaint')->name('guru-bk.complaints.archive');
        Route::get('/guru-bk/pengaduan/{complaint}', [FormalComplaintController::class, 'counselorShow'])->whereNumber('complaint')->name('guru-bk.complaints.show');
        Route::patch('/guru-bk/pengaduan/{complaint}', [FormalComplaintController::class, 'counselorUpdate'])->whereNumber('complaint')->name('guru-bk.complaints.update');
        Route::post('/guru-bk/pengaduan/{complaint}/pesan', [FormalComplaintController::class, 'counselorReply'])->whereNumber('complaint')->middleware('throttle:10,1')->name('guru-bk.complaints.reply');
        Route::post('/guru-bk/pengaduan/{complaint}/eskalasi', [FormalComplaintController::class, 'counselorEscalate'])->whereNumber('complaint')->name('guru-bk.complaints.escalate');
        Route::get('/guru-bk/konsultasi', [ConsultationController::class, 'counselorIndex'])->name('guru-bk.consultations.index');
        Route::post('/guru-bk/konsultasi/{consultation}/tanggapan', [ConsultationController::class, 'counselorRespond'])->whereNumber('consultation')->name('guru-bk.consultations.respond');
        Route::get('/guru-bk/ruang-cerita', [StoryConversationController::class, 'counselorIndex'])->name('guru-bk.stories.index');
        Route::get('/guru-bk/ruang-cerita/{conversation}', [StoryConversationController::class, 'counselorShow'])->whereNumber('conversation')->name('guru-bk.stories.show');
        Route::post('/guru-bk/ruang-cerita/{conversation}/pesan', [StoryConversationController::class, 'counselorReply'])->whereNumber('conversation')->name('guru-bk.stories.reply');
        Route::post('/guru-bk/ruang-cerita/{conversation}/tutup', [StoryConversationController::class, 'counselorClose'])->whereNumber('conversation')->name('guru-bk.stories.close');
        Route::get('/guru-bk/dashboard', [DashboardController::class, 'guruBK'])
            ->name('guru-bk.dashboard');
    });

    Route::middleware('role:student')->group(function () {
        Route::get('/murid/poin-pelanggaran', [StudentDisciplineController::class, 'studentViolationSummary'])->name('student.discipline.summary');
        Route::post('/murid/poin-pelanggaran/{violation}/tanggapan', [StudentDisciplineController::class, 'respondToViolation'])->whereNumber('violation')->name('student.discipline.respond');
        Route::get('/murid/tugas-skorsing', [StudentDisciplineController::class, 'studentTasks'])->name('student.suspension-tasks.index');
        Route::post('/murid/tugas-skorsing/{task}', [StudentDisciplineController::class, 'submitTask'])->whereNumber('task')->name('student.suspension-tasks.submit');
        Route::get('/murid/edukasi-anti-bullying', [AntiBullyingEducationController::class, 'studentIndex'])->name('student.anti-bullying-education.index');
        Route::post('/murid/edukasi-anti-bullying/deklarasi', [AntiBullyingEducationController::class, 'acceptDeclaration'])->name('student.anti-bullying-education.declaration.accept');
        Route::get('/murid/pengaduan', [FormalComplaintController::class, 'studentIndex'])->name('student.complaints.index');
        Route::post('/murid/pengaduan', [FormalComplaintController::class, 'studentStore'])->name('student.complaints.store');
        Route::post('/murid/pengaduan/{complaint}/pesan', [FormalComplaintController::class, 'studentReply'])->whereNumber('complaint')->middleware('throttle:10,1')->name('student.complaints.reply');
        Route::get('/murid/konsultasi', [ConsultationController::class, 'studentIndex'])->name('student.consultations.index');
        Route::post('/murid/konsultasi', [ConsultationController::class, 'studentStore'])->name('student.consultations.store');
        Route::get('/murid/ruang-cerita', [StoryConversationController::class, 'studentIndex'])->name('student.stories.index');
        Route::post('/murid/ruang-cerita', [StoryConversationController::class, 'studentStore'])->name('student.stories.store');
        Route::get('/murid/ruang-cerita/{conversation}', [StoryConversationController::class, 'studentShow'])->whereNumber('conversation')->name('student.stories.show');
        Route::post('/murid/ruang-cerita/{conversation}/pesan', [StoryConversationController::class, 'studentReply'])->whereNumber('conversation')->name('student.stories.reply');
        Route::get('/murid/dashboard', [DashboardController::class, 'student'])
            ->name('student.dashboard');
    });

    Route::middleware('role:principal')->group(function () {
        Route::get('/kepala-sekolah/pengaduan/{complaint}/bukti', [FormalComplaintController::class, 'downloadEvidence'])->whereNumber('complaint')->name('principal.complaints.evidence');
        Route::get('/kepala-sekolah/pengaduan', [FormalComplaintController::class, 'principalIndex'])->name('principal.complaints.index');
        Route::patch('/kepala-sekolah/pengaduan/{complaint}/penanggung-jawab', [FormalComplaintController::class, 'principalAssignCounselor'])->whereNumber('complaint')->name('principal.complaints.counselor.assign');
        Route::post('/kepala-sekolah/pengaduan/{complaint}/tim', [FormalComplaintController::class, 'principalAssignTeam'])->whereNumber('complaint')->name('principal.complaints.team.assign');
        Route::get('/kepala-sekolah/dashboard', [DashboardController::class, 'principal'])
            ->name('principal.dashboard');
    });

    Route::middleware('role:anti_bullying')->group(function () {
        Route::get('/anti-bullying/kasus/{complaint}/bukti', [FormalComplaintController::class, 'downloadEvidence'])->whereNumber('complaint')->name('anti-bullying.complaints.evidence');
        Route::get('/anti-bullying/kasus', [FormalComplaintController::class, 'antiBullyingIndex'])->name('anti-bullying.complaints.index');
        Route::patch('/anti-bullying/penugasan/{assignment}', [FormalComplaintController::class, 'antiBullyingUpdate'])->whereNumber('assignment')->name('anti-bullying.complaints.update');
        Route::get('/anti-bullying/dashboard', [DashboardController::class, 'antiBullying'])
            ->name('anti-bullying.dashboard');
    });
});
