<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\FilialController;
use App\Http\Controllers\ClinicController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\IncomingInvoiceController;
use App\Http\Controllers\OutgoingInvoiceController;
use App\Http\Controllers\SchedulerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MaterialCategoriesController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ProducerController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\SizeController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\CabinetController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PatientStatusController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ActController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\VisitScheduleStatusController;
use App\Http\Controllers\MoneyInController;
use App\Http\Controllers\MoneyOutController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\SalaryController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProfessionalProfileController;
use App\Http\Controllers\ProfessionalEducationController;
use App\Http\Controllers\ProfessionalAttachmentController;
use App\Http\Controllers\ProfessionalQualificationController;
use App\Http\Controllers\ProfessionalCertificateController;
use App\Http\Controllers\ProfessionalDocumentController;
use App\Http\Controllers\ClinicInvitationController;
use App\Http\Controllers\ProfessionalInvitationController;
use App\Http\Controllers\Reports\StoreBalanceController;
use App\Http\Controllers\Reports\StoreBatchesController;
use App\Http\Controllers\Reports\StoreTurnoverController;
use App\Http\Controllers\Reports\StoreInstrumentResourceController;
use App\Http\Controllers\Reports\StoreLossesController;
use App\Http\Controllers\StoreMaterialSettingController;
use App\Http\Controllers\Reports\StoreCriticalStockReportController;
use App\Http\Controllers\Reports\StoreCriticalStockController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\InventoryController;

use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});
Route::get('/clinic-new', [ClinicController::class, 'create'])
    ->name('clinic.new');

//Route::get('/dashboard', function () {
//    return Inertia::render('Dashboard');
//})->middleware(['auth', 'verified'])->name('dashboard.index');
Route::get('/dashboard-select', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard.select');

Route::get('/dashboard', [DashboardController::class, 'indexFilial'])
    ->middleware(['auth', 'verified', 'clinic_context'])->name('dashboard.filial');

Route::get('/dashboard-select', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard.select');

//Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])
//    ->middleware(['auth', 'verified'])->name('dashboard.select');

Route::get('/clinic/accept', [App\Http\Controllers\Auth\AuthenticatedSessionController::class, 'accept'])
    ->name('clinic.accept');

Route::get(
    '/invitations/{token}',
    [ProfessionalInvitationController::class, 'open']
)
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('invitations.open');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/view-professional-profile/{id}', [
        ProfessionalProfileController::class,
        'view',
    ])->name('professional-profile.view');


    Route::get('/professional-profile', [
        ProfessionalProfileController::class,
        'index',
    ])->name('professional-profile.index');

    Route::get('/professional-profile', [
        ProfessionalProfileController::class,
        'index',
    ])->name('professional-profile.index');

    Route::patch('/professional-profile', [
        ProfessionalProfileController::class,
        'update',
    ])->name('professional-profile.update');

    Route::post('/professional-profile/avatar', [
        ProfessionalProfileController::class,
        'updateAvatar',
    ])->name('professional-profile.avatar.update');

    Route::get('/professional-profile/avatar', [
        ProfessionalProfileController::class,
        'showAvatar',
    ])->name('professional-profile.avatar.show');

    Route::delete('/professional-profile/avatar', [
        ProfessionalProfileController::class,
        'destroyAvatar',
    ])->name('professional-profile.avatar.destroy');

    Route::prefix('professional-profile/education')
        ->name('professional-profile.education.')
        ->controller(ProfessionalEducationController::class)
        ->group(function () {
            Route::post('/', 'store')
                ->name('store');

            Route::patch('/{education}', 'update')
                ->whereNumber('education')
                ->name('update');

            Route::delete('/{education}', 'destroy')
                ->whereNumber('education')
                ->name('destroy');
        });
    Route::prefix('professional-profile/attachments')
        ->name('professional-profile.attachments.')
        ->controller(ProfessionalAttachmentController::class)
        ->group(function () {

            Route::post('/{type}/{attachable}', 'store')
                ->whereNumber('attachable')
                ->name('store');

            Route::get('/{attachment}/view', 'show')
                ->whereNumber('attachment')
                ->name('show');

            Route::get('/{attachment}/download', 'download')
                ->whereNumber('attachment')
                ->name('download');

            Route::delete('/{attachment}', 'destroy')
                ->whereNumber('attachment')
                ->name('destroy');
        });

    Route::prefix('professional-profile/qualification')
        ->name('professional-profile.qualification.')
        ->controller(ProfessionalQualificationController::class)
        ->group(function () {
            Route::post('/', 'store')
                ->name('store');

            Route::patch('/{qualification}', 'update')
                ->whereNumber('qualification')
                ->name('update');

            Route::delete('/{qualification}', 'destroy')
                ->whereNumber('qualification')
                ->name('destroy');
        });

    Route::prefix('professional-profile/certificate')
        ->name('professional-profile.certificate.')
        ->controller(ProfessionalCertificateController::class)
        ->group(function () {
            Route::post('/', 'store')
                ->name('store');

            Route::patch('/{certificate}', 'update')
                ->whereNumber('certificate')
                ->name('update');

            Route::delete('/{certificate}', 'destroy')
                ->whereNumber('certificate')
                ->name('destroy');
        });

    Route::prefix('professional-profile/document')
        ->name('professional-profile.document.')
        ->controller(ProfessionalDocumentController::class)
        ->group(function () {
            Route::post('/', 'store')
                ->name('store');

            Route::patch('/{document}', 'update')
                ->whereNumber('document')
                ->name('update');

            Route::delete('/{document}', 'destroy')
                ->whereNumber('document')
                ->name('destroy');
        });

    Route::get(
        '/professional-profile/invitations',
        [ProfessionalInvitationController::class, 'index']
    )->name('professional-profile.invitations.index');

    Route::prefix('professional-profile/invitations')
        ->name('professional-profile.invitations.')
        ->group(function () {
            Route::patch(
                '/{invitation}/accept',
                [ProfessionalInvitationController::class, 'accept']
            )->whereNumber('invitation')->name('accept');

            Route::patch(
                '/{invitation}/reject',
                [ProfessionalInvitationController::class, 'reject']
            )->whereNumber('invitation')->name('reject');
        });

    Route::patch(
        '/professional-profile/security/password',
        [ProfileController::class, 'updatePassword']
    )->name('professional-profile.security.password');

    Route::patch(
        '/professional-profile/security/account',
        [ProfileController::class, 'update']
    )->name('professional-profile.security.account');
});

Route::middleware(['auth'])->prefix('chatify/v1')->group(function () {
    // Список пользователей / клиентов для чата
    Route::get('/users', [ChatController::class, 'getChatCustomers'])->name('chat.customers');

    // Список диалогов с последними сообщениями
    Route::get('/conversations', [ChatController::class, 'getConversations'])->name('chat.conversations');
    // Меняем {conversation} на {conversationId}, чтобы пакет не перехватывал запрос
    Route::get('/messages/{conversationId}', [ChatController::class, 'getMessages'])->name('chat.messages');
    // История сообщений конкретного диалога
    Route::get('/messages/{conversation}', [ChatController::class, 'getMessages'])->name('chat.messages');

// 💥 Убираем лишний префикс chatify/v1 здесь:
    Route::post('/read/{conversationId}', [ChatController::class, 'markAsRead']);
});


Route::middleware('auth')->group(function () {
    Route::get('/test/conversations', [CabinetController::class, 'getConversations'])->name('test.conversations');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/update', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/clinic/create', [ClinicController::class, 'create'])->name('clinic.create');
    Route::post('/clinic/update', [ClinicController::class, 'update'])->name('clinic.update');
//    Route::get('/enter-filial', [ClinicController::class, 'filialEnter'])->name('filial.enter');
    Route::post('/enter-filial', [ClinicController::class, 'filialEnter'])
        ->middleware(['auth', 'verified'])
        ->name('filial.enter');
    Route::post('/clinic/findProducers', [ClinicController::class, 'findProducer'])->name('find.producer');

//    Route::get('/clinic/accept', [ClinicController::class, 'accept'])->name('clinic.accept');

    // Clinic workspace: authenticated user with an assigned clinic and filial.
    Route::middleware('clinic_context')->group(function () {
        Route::prefix('reports')
            ->name('reports.')
            ->group(function () {
                Route::prefix('store')
                    ->name('store.')
                    ->group(function () {
                        Route::get(
                            '/balances',
                            [StoreBalanceController::class, 'index']
                        )->name('balances');

                        Route::get(
                            '/batches',
                            [StoreBatchesController::class, 'index']
                        )->name('batches');

                        Route::get(
                            '/turnover',
                            [StoreTurnoverController::class, 'index']
                        )->name('turnover');

                        Route::get(
                            '/turnover/details',
                            [StoreTurnoverController::class, 'details']
                        )->name('turnover.details');

                        Route::get(
                            '/instrument-resource',
                            [StoreInstrumentResourceController::class, 'index']
                        )->name('instrument-resource');

                        Route::get(
                            '/instrument-resource/details',
                            [StoreInstrumentResourceController::class, 'details']
                        )->name('instrument-resource.details');

                        Route::get('/losses', [StoreLossesController::class, 'index'])
                            ->name('losses');

                        Route::get('/losses/details', [StoreLossesController::class, 'details'])
                            ->name('losses.details');

                        Route::get(
                            '/critical-stock',
                            [StoreCriticalStockController::class, 'index']
                        )->name('critical-stock');
                    });
                Route::get(
                    '/critical-stock',
                    [StoreCriticalStockReportController::class, 'index']
                )->name('critical-stock');


            });

        Route::get('/roles', [RoleController::class, 'index'])->name('role.index');
        Route::get('/role/create', [RoleController::class, 'create'])->name('role.create');
        Route::get('/role/edit/{id}', [RoleController::class, 'edit'])->name('role.edit');
        Route::post('/role/update/{id}', [RoleController::class, 'update'])->name('role.update');
        Route::post('/role/store/', [RoleController::class, 'store'])->name('role.store');
    //    Route::get('/clinic/roles', [RoleController::class, 'index'])->name('role.index')
    //    ->middleware('can:clinic-create');

        Route::get('/filials', [FilialController::class, 'index'])->name('clinic.filials');
        Route::get('/filial/edit/{id}', [FilialController::class, 'edit'])->name('filial.edit');
        Route::get('/filial/show/{id}', [FilialController::class, 'show'])->name('filial.show');
        Route::get('/filial/create', [FilialController::class, 'create'])->name('filial.create');
        Route::post('/filial/update', [FilialController::class, 'update'])->name('filial.update');

        Route::get('/patients', [PatientController::class, 'index'])->name('patient.index');
        Route::post('/patients', [PatientController::class, 'index'])->name('patient.index');
        Route::get('/patient/create', [PatientController::class, 'create'])->name('patient.create');
        Route::get('/patient/edit/{id}', [PatientController::class, 'edit'])->name('patient.edit');
        Route::post('/patient/update-formula', [PatientController::class, 'updateFormula'])->name('patient.updateFormula');
        Route::post('/patient/update-perio', [PatientController::class, 'updatePerio'])->name('patient.updatePerio');
        Route::post('/patient/update-psr', [PatientController::class, 'updatePSR'])->name('patient.updatePSR');
        Route::post('/patient/update', [PatientController::class, 'update'])->name('patient.update');
        Route::get('/patient/view/{id}/{eventId}', [PatientController::class, 'view'])->name('patient.view');
        Route::get('/patient/view/{id}', [PatientController::class, 'view'])->name('patient.view');
        Route::get('/patient/plans/{id}', [PatientController::class, 'viewPlans'])->name('patient.viewPlans');
        Route::get('/patient/plan-create/{id}', [PatientController::class, 'createPlan'])->name('patient.createPlan');
        Route::get('/patient/plan-edit/{id}', [PatientController::class, 'editPlan'])->name('patient.editPlan');
        Route::post('/patient/{id}/plans', [PatientController::class, 'savePlan'])->name('patient.savePlan');
        Route::put('/patient/{patientId}/plans/{planId}', [PatientController::class, 'updatePlan'])->name('patient.updatePlan');
        Route::post('/patient/create-treatment', [PatientController::class, 'createTreatment'])->name('patient.createTreatment');
        Route::post('/patient/{patientId}/plans/{planId}/stages', [PatientController::class, 'addStage'])
            ->name('patient.plans.addStage');
        Route::get('/patient/{id}/visits/slots', [PatientController::class, 'daySlots'])
            ->name('patient.visits.slots');
        Route::post('/patient/{id}/visits/quick-book', [PatientController::class, 'storeQuickVisit'])
            ->name('patient.visits.quickBook');
        Route::get('/patient/cliniccard/{id}', [PatientController::class, 'cliniccard'])->name('patient.cliniccard');
        Route::get('/patient/finances/{id}', [PatientController::class, 'view'])->name('patient.finances');
        Route::post('/patient/finances', [PatientController::class, 'view'])->name('patient.');
        Route::post('/patient/finances/{id}', [PatientController::class, 'view'])->name('patient.viewFinances');
        Route::post('/patient/documents/upload', [PatientController::class, 'uploadDocuments'])
            ->name('patient.documents.upload');

        Route::get('/scheduler-visit-statuses', [VisitScheduleStatusController::class, 'index'])->name('scheduler-visit-status.index');
        Route::get('/scheduler-visit-status/create', [VisitScheduleStatusController::class, 'create'])->name('scheduler-visit-status.create');
        Route::get('/scheduler-visit-status/edit/{id}', [VisitScheduleStatusController::class, 'edit'])->name('scheduler-visit-status.edit');
        Route::post('/scheduler-visit-status/update', [VisitScheduleStatusController::class, 'update'])->name('scheduler-visit-status.update');

        Route::get('/patient-statuses', [PatientStatusController::class, 'index'])->name('patient-status.index');
        Route::get('/patient-status/create', [PatientStatusController::class, 'create'])->name('patient-status.create');
        Route::get('/patient-status/edit/{id}', [PatientStatusController::class, 'edit'])->name('patient-status.edit');
        Route::post('/patient-status/update', [PatientStatusController::class, 'update'])->name('patient.status.update');

        Route::get('/visit-schedule-statuses', [VisitScheduleStatusController::class, 'index'])->name('visit-schedule-status.index');
        Route::get('/visit-schedule-status/create', [VisitScheduleStatusController::class, 'create'])->name('visit-schedule-status.create');
        Route::get('/visit-schedule-status/edit/{id}', [VisitScheduleStatusController::class, 'edit'])->name('visit-schedule-status.edit');
        Route::post('/visit-schedule-status/update', [VisitScheduleStatusController::class, 'update'])->name('visit-schedule-status.update');

        Route::get('/formula/edit/{id}', [PatientController::class, 'formulaEdit'])->name('patient.formula.edit');
        Route::get('/formula/copy/{id}', [PatientController::class, 'formulaCopy'])->name('patient.formula.copy');
        Route::get('/perio/edit/{id}', [PatientController::class, 'perioEdit'])->name('patient.perio.edit');
        Route::get('/perio/copy/{id}', [PatientController::class, 'perioCopy'])->name('patient.perio.copy');
        Route::get('/psr/edit/{id}', [PatientController::class, 'psrEdit'])->name('patient.psr.edit');
        Route::get('/psr/copy/{id}', [PatientController::class, 'psrCopy'])->name('patient.psr.copy');
        Route::get('/import-data', [ImportController::class, 'index'])->name('import.index');
        Route::post('/import/save', [ImportController::class, 'update'])->name('import.update');

        Route::get('/stores', [StoreController::class, 'index'])->name('store.index');
        Route::get('/store/create', [StoreController::class, 'create'])->name('store.create');
        Route::get('/store/edit/{id}', [StoreController::class, 'edit'])->name('store.edit');
        Route::post('/store/update', [StoreController::class, 'update'])->name('store.update');

        Route::prefix('store/material-settings')
            ->name('store.material-settings.')
            ->group(function () {
                Route::get(
                    '/{storeId}',
                    [StoreMaterialSettingController::class, 'index']
                )->whereNumber('storeId')->name('index');

                Route::post(
                    '/',
                    [StoreMaterialSettingController::class, 'save']
                )->name('save');

                Route::post('/bulk', [
                    StoreMaterialSettingController::class,
                    'bulk',
                ])->name('bulk');

                Route::delete(
                    '/{storeId}/{materialId}',
                    [StoreMaterialSettingController::class, 'destroy']
                )->whereNumber(['storeId', 'materialId'])->name('destroy');
            });

        Route::get('/units', [UnitController::class, 'index'])->name('unit.index');
        Route::get('/unit/create', [UnitController::class, 'create'])->name('unit.create');
        Route::get('/unit/edit/{id}', [UnitController::class, 'edit'])->name('unit.edit');
        Route::get('/unit/delete/{id}', [UnitController::class, 'delete'])->name('unit.delete');
        Route::put('/unit/update/{id}', [UnitController::class, 'update'])->name('unit.update');
        Route::post('/unit/update', [UnitController::class, 'update'])->name('unit.update');

        Route::get('/taxes', [TaxController::class, 'index'])->name('tax.index');
        Route::get('/tax/create', [TaxController::class, 'create'])->name('tax.create');
        Route::get('/tax/edit/{id}', [TaxController::class, 'edit'])->name('tax.edit');
        Route::get('/tax/delete/{id}', [TaxController::class, 'delete'])->name('tax.delete');
        Route::post('/tax/update', [TaxController::class, 'update'])->name('tax.update');

        Route::get('/material-categories', [MaterialCategoriesController::class, 'index'])->name('material.categories.index');
        Route::get('/material-category/create', [MaterialCategoriesController::class, 'create'])->name('material.categories.create');
        Route::get('/material-category/edit/{id}', [MaterialCategoriesController::class, 'edit'])->name('material.categories.edit');
        Route::get('/material-category/delete/{id}', [MaterialCategoriesController::class, 'delete'])->name('material.categories.delete');
        Route::post('/material-category/update', [MaterialCategoriesController::class, 'update'])->name('material.categories.update');

        Route::get('/producers', [ProducerController::class, 'index'])->name('producer.index');
        Route::get('/producer/create', [ProducerController::class, 'create'])->name('producer.create');
        Route::get('/producer/edit/{id}', [ProducerController::class, 'edit'])->name('producer.edit');
        Route::put('/producer/update/{id}', [ProducerController::class, 'update'])->name('producer.update');
        Route::post('/producer/update', [ProducerController::class, 'update'])->name('producer.update');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('supplier.index');
        Route::get('/supplier/create', [SupplierController::class, 'create'])->name('supplier.create');
        Route::get('/supplier/edit/{id}', [SupplierController::class, 'edit'])->name('supplier.edit');
        Route::put('/supplier/update/{id}', [SupplierController::class, 'update'])->name('supplier.update.id');
        Route::post('/supplier/update', [SupplierController::class, 'update'])->name('supplier.update');

        Route::get('/sizes', [SizeController::class, 'index'])->name('size.index');
        Route::get('/size/create', [SizeController::class, 'create'])->name('size.create');
        Route::get('/size/edit/{id}', [SizeController::class, 'edit'])->name('size.edit');
        Route::post('/size/update', [SizeController::class, 'update'])->name('size.update');

        Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-method.index');
        Route::get('/payment-method/create', [PaymentMethodController::class, 'create'])->name('payment-method.create');
        Route::get('/payment-method/edit/{id}', [PaymentMethodController::class, 'edit'])->name('payment-method.edit');
        Route::get('/payment-method/delete/{id}', [PaymentMethodController::class, 'delete'])->name('payment-method.delete');
        Route::post('/payment-method/update', [PaymentMethodController::class, 'update'])->name('payment-method.update');

        Route::get('/cabinets', [CabinetController::class, 'index'])->name('cabinet.index');
        Route::get('/cabinet/create', [CabinetController::class, 'create'])->name('cabinet.create');
        Route::get('/cabinet/edit/{id}', [CabinetController::class, 'edit'])->name('cabinet.edit');
        Route::post('/cabinet/update', [CabinetController::class, 'update'])->name('cabinet.update');

        Route::get('/materials', [MaterialController::class, 'index'])->name('material.index');
        Route::get('/material/create', [MaterialController::class, 'create'])->name('material.create');
        Route::get('/material/edit/{id}', [MaterialController::class, 'edit'])->name('material.edit');
    //    Route::post('/material/update', [MaterialController::class, 'update'])->name('material.update');
        Route::post('/material/update', [
            MaterialController::class,
            'update'
        ])
            ->name('material.update');
        Route::post('/material/findBySize', [MaterialController::class, 'findSize'])
            ->name('material.findSize');
        Route::post('/material/findPercent', [MaterialController::class, 'findPercent'])
            ->name('material.findPercent');
        Route::post('/material/findMaterial', [MaterialController::class, 'findMaterial'])
            ->name('material.findMaterial');
        Route::post('/material/findMaterialCalc', [MaterialController::class, 'findMaterialCalc'])
            ->name('material.findMaterialCalc');


        Route::get('/acts', [ActController::class, 'index'])->name('act.index');
        Route::get('/act/create', [ActController::class, 'create'])->name('act.create');
        Route::get('/act/edit/{id}', [ActController::class, 'edit'])->name('act.edit');
        Route::post('/act/update', [ActController::class, 'update'])->name('act.updated');

        // Інвентаризація та введення початкових залишків
        Route::get('/inventory', [InventoryController::class, 'index'])
            ->name('inventory.index');

        Route::get('/inventory/create', [InventoryController::class, 'create'])
            ->name('inventory.create');

        Route::get('/inventory/edit/{id}', [InventoryController::class, 'edit'])
            ->whereNumber('id')
            ->name('inventory.edit');

        Route::get('/inventory/view/{id}', [InventoryController::class, 'view'])
            ->whereNumber('id')
            ->name('inventory.view');

        Route::post('/inventory/update', [InventoryController::class, 'update'])
            ->name('inventory.updated');

        Route::post('/inventory/post/{id}', [InventoryController::class, 'post'])
            ->whereNumber('id')
            ->name('inventory.post');

        Route::delete('/inventory/{id}', [InventoryController::class, 'destroy'])
            ->whereNumber('id')
            ->name('inventory.destroy');

        Route::post('/inventory/{id}/materials', [InventoryController::class, 'addMaterials'])
            ->whereNumber('id')
            ->name('inventory.materials.add');

        Route::delete('/inventory/{id}/materials', [InventoryController::class, 'removeMaterials'])
            ->whereNumber('id')
            ->name('inventory.materials.remove');

        Route::post('/inventory/{id}/counts', [InventoryController::class, 'saveCounts'])
            ->whereNumber('id')
            ->name('inventory.counts.save');

        Route::post('/inventory/{id}/surplus', [InventoryController::class, 'saveSurplus'])
            ->whereNumber('id')
            ->name('inventory.surplus.save');

        Route::delete('/inventory/{id}/surplus/{itemId}', [InventoryController::class, 'deleteSurplus'])
            ->whereNumber(['id', 'itemId'])
            ->name('inventory.surplus.destroy');

        Route::post('/inventory/{id}/recount', [InventoryController::class, 'recount'])
            ->whereNumber('id')
            ->name('inventory.recount');

        Route::post('/inventory/{id}/confirm-empty', [InventoryController::class, 'confirmEmpty'])
            ->whereNumber('id')
            ->name('inventory.confirm-empty');

        Route::post('/inventory/{id}/materials/search', [InventoryController::class, 'searchMaterials'])
            ->whereNumber('id')
            ->name('inventory.materials.search');

        Route::get('/stock-transfer', [StockTransferController::class, 'index'])
            ->name('stock-transfer.index');

        Route::get('/stock-transfer/create', [StockTransferController::class, 'create'])
            ->name('stock-transfer.create');

        Route::post('/stock-transfer/selection/materials/search', [
            StockTransferController::class,
            'searchSelectionMaterials'
        ])->name('stock-transfer.selection.materials');

        Route::get('/stock-transfer/selection/batches', [
            StockTransferController::class,
            'selectionBatches'
        ])->name('stock-transfer.selection.batches');

        Route::get('/stock-transfer/edit/{id}', [StockTransferController::class, 'edit'])
            ->whereNumber('id')
            ->name('stock-transfer.edit');

        Route::get('/stock-transfer/view/{id}', [StockTransferController::class, 'view'])
            ->whereNumber('id')
            ->name('stock-transfer.view');

        Route::post('/stock-transfer/update', [StockTransferController::class, 'update'])
            ->name('stock-transfer.update');

        Route::post('/stock-transfer/preview/{id}', [StockTransferController::class, 'preview'])
            ->whereNumber('id')
            ->name('stock-transfer.preview');

        Route::post('/stock-transfer/post/{id}', [StockTransferController::class, 'post'])
            ->whereNumber('id')
            ->name('stock-transfer.post');

        Route::delete('/stock-transfer/{id}', [StockTransferController::class, 'destroy'])
            ->whereNumber('id')
            ->name('stock-transfer.destroy');

        Route::post('/stock-transfer/{id}/materials/search', [StockTransferController::class, 'searchMaterials'])
            ->whereNumber('id')
            ->name('stock-transfer.materials.search');

        Route::get('/stock-transfer/{id}/batches', [StockTransferController::class, 'batches'])
            ->whereNumber('id')
            ->name('stock-transfer.batches');

        Route::get('/money-in', [MoneyInController::class, 'index'])->name('money-in.index');
        Route::get('/money-in/view/{id}', [MoneyInController::class, 'show'])->name('money-in.view');
        Route::post('/money-in/update', [MoneyInController::class, 'update'])->name('money-in.updated');

        Route::get('/money-out', [MoneyOutController::class, 'index'])->name('money-out.index');
        Route::get('/money-out/create', [MoneyOutController::class, 'create'])->name('money-out.create');
        Route::get('/money-out/edit/{id}', [MoneyOutController::class, 'edit'])->name('money-out.edit');
        Route::post('/money-out/update', [MoneyOutController::class, 'update'])->name('money-out.updated');

        Route::get('/invoice-incoming', [IncomingInvoiceController::class, 'index'])->name('invoice.incoming.index');
        Route::get('/invoice-incoming/create', [IncomingInvoiceController::class, 'create'])->name('invoice.incoming.create');
        Route::get('/invoice-incoming/edit/{id}', [IncomingInvoiceController::class, 'edit'])->name('invoice.incoming.edit');
        Route::get('/invoice-incoming/view/{id}', [IncomingInvoiceController::class, 'view'])->name('invoice.incoming.view');
        Route::post('/invoice-incoming/update', [IncomingInvoiceController::class, 'update'])->name('invoice.incoming.updated');
        Route::post('/invoice-incoming/payment', [IncomingInvoiceController::class, 'payment'])->name('invoice.incoming.payment');
        Route::delete(
            '/invoice-incoming/{id}',
            [IncomingInvoiceController::class, 'destroy']
        )
            ->whereNumber('id')
            ->name('invoice.incoming.destroy');



        Route::get('/invoice-outgoing', [OutgoingInvoiceController::class, 'index'])->name('invoice.index');
        Route::get('/invoice-outgoing/create', [OutgoingInvoiceController::class, 'create'])->name('invoice.create');
        Route::get('/invoice-outgoing/edit/{id}', [OutgoingInvoiceController::class, 'edit'])->name('invoice.edit');
        Route::post('/invoice-outgoing/update', [OutgoingInvoiceController::class, 'update'])->name('invoice.updated');
        Route::get('/invoice-outgoing/view/{id}', [OutgoingInvoiceController::class, 'view'])
            ->name('invoice.view');

        Route::post('/invoice-outgoing/preview/{id}', [OutgoingInvoiceController::class, 'preview'])
            ->name('invoice.preview');

        Route::post('/invoice-outgoing/post/{id}', [OutgoingInvoiceController::class, 'post'])
            ->name('invoice.post');

        Route::delete('/invoice-outgoing/delete/{id}', [OutgoingInvoiceController::class, 'destroy'])
            ->name('invoice.destroy');

        Route::post('/service-category/update', [ServiceController::class, 'updateServiceCategory'])->name('service.categories.parent.update');
        Route::get('/services', [ServiceController::class, 'index'])->name('service.index');
        Route::get('/service/create', [ServiceController::class, 'create'])->name('service.categories.create');
        Route::get('/service/edit/{id}', [ServiceController::class, 'edit'])->name('service.categories.edit');
        Route::post('/service/update', [ServiceController::class, 'update'])->name('service.update');
        Route::post('/service/findService', [ServiceController::class, 'findService'])->name('service.categories.findService');
        Route::post('/service/findServiceItems', [ServiceController::class, 'findServiceItems'])->name('service.categories.findServiceItems');
        Route::post('/act/fifo-preview', [ActController::class, 'fifoPreview'])->name('act.fifo-preview');
        Route::post('/act/fifo-preview-func', [ActController::class, 'fifoPreview'])->name('act.fifo-preview');
        Route::post('/material/find', [ActController::class, 'findMaterial'])->name('act.findMaterial');

        Route::prefix('salary')->name('salary.')->group(function () {

            Route::get('/employee/{userId}', [
                SalaryController::class,
                'employee'
            ])->whereNumber('userId')->name('employee');

            Route::get('/settings', [SalaryController::class, 'settings'])
                ->name('settings');

            Route::post('/settings', [SalaryController::class, 'storeSettings'])
                ->name('settings.store');

        });

        // REPORTS ROUTES
        Route::get('/report-balance', [ReportController::class, 'balance'])->name('report.balance');
        Route::post('/report/generateBalanceReport', [ReportController::class, 'generateBalanceReport'])->name('report.generateBalanceReport');

        Route::get('/report-invoices', [ReportController::class, 'invoices'])->name('report.invoices');
        Route::post('/report/generateInvoicesReport', [ReportController::class, 'generateInvoicesReport'])->name('report.generateInvoicesReport');

        Route::get('/report-patients/{value}', [ReportController::class, 'fetchPatient'])->name('report.fetchPatient');

        Route::get('/report/salary-report', [ReportController::class, 'monthlyReport'])->name('report.salary.report');



        Route::get('/scheduler', [SchedulerController::class, 'index'])->name('scheduler.index');
        Route::post('/scheduler/update', [SchedulerController::class, 'update'])->name('scheduler.update');
        Route::get('/scheduler/fetchEvents', [SchedulerController::class, 'fetchEvents'])->name('scheduler.fetchEvents');
        Route::get('/scheduler/findPatients', [SchedulerController::class, 'fetchPatients'])->name('scheduler.fetchPatients');
        Route::get('/scheduler/updatePeriod', [SchedulerController::class, 'updatePeriod'])->name('scheduler.updatePeriod');
        Route::post('/scheduler/update-event', [SchedulerController::class, 'updateEvent'])->name('scheduler.updateEvent');

        Route::put('/scheduler/update-position/{id}', [SchedulerController::class, 'updatePosition'])->name('scheduler.update-position');


        Route::get('/currency', [CurrencyController::class, 'index'])->name('currency.index');
        Route::get('/currency/edit/{id}', [CurrencyController::class, 'edit'])->name('currency.edit');
        Route::post('/currency/update', [CurrencyController::class, 'update'])->name('currency.updated');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customer.index');
        Route::get('/customer/create', [CustomerController::class, 'create'])->name('customer.create');
        Route::get('/customer/edit/{id}', [CustomerController::class, 'edit'])->name('customer.edit');
        Route::get('/customer/show/{id}', [CustomerController::class, 'show'])->name('customer.show');
        Route::post('/customer/update', [CustomerController::class, 'update'])->name('customer.update');
        Route::get('/customer/assign/{id}', [CustomerController::class, 'assign'])->name('customer.assign');
        Route::post('/customer/assign-submit', [CustomerController::class, 'assignSubmit'])->name('customer.assignSubmit');
        Route::post('/customer/findByEmail', [CustomerController::class, 'findByEmail'])->name('customer.findByEmail');
        Route::get('/customer/calculate-salary/{id}', [CustomerController::class, 'salaryCalc'])->name('customer.salaryCalc');
        Route::post('/customer/store-salary-settings', [CustomerController::class, 'storeSalarySettings'])->name('customer.storeSalarySettings');

        Route::prefix('customer/invitations')
            ->name('customer.invitations.')
            ->group(function () {

                Route::get('/', [
                    ClinicInvitationController::class,
                    'index'
                ])
                    ->middleware('clinic_permission:customer-view')
                    ->name('index');

                Route::post('/', [
                    ClinicInvitationController::class,
                    'store'
                ])
                    ->middleware('clinic_permission:customer-invite')
                    ->name('store');

                Route::patch('/{invitation}/cancel', [
                    ClinicInvitationController::class,
                    'cancel'
                ])
                    ->middleware('clinic_permission:customer-invite')
                    ->whereNumber('invitation')
                    ->name('cancel');
            });
    });

    Route::post('/chat/update', [ChatController::class, 'saveMessage'])->name('chat.saveMessage');
});

require __DIR__.'/auth.php';
