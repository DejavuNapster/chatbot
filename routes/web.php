<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BrowserActionController;
use App\Http\Controllers\BrowserController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CommandAccessController;
use App\Http\Controllers\CommandController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\ContextController;
use App\Http\Controllers\DesktopActionController;
use App\Http\Controllers\DesktopController;
use App\Http\Controllers\FilePlanController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MemoryChangeController;
use App\Http\Controllers\MemoryController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PanelConversationController;
use App\Http\Controllers\PanelFileController;
use App\Http\Controllers\PanelHistoryController;
use App\Http\Controllers\PcAccessController;
use App\Http\Controllers\PermissionRequestController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ProviderModelController;
use App\Http\Controllers\ServerToolController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SkillDraftController;
use App\Http\Controllers\SkillImportController;
use App\Http\Controllers\ToolServerController;
use App\Http\Controllers\ToolUseController;
use App\Http\Controllers\TurnController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::post('/login/create', [LoginController::class, 'create'])->name('login.create');
});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/c/{conversation}', [ChatController::class, 'show'])->name('chat.show');
    Route::patch('/c/{conversation}', [ChatController::class, 'update'])->name('chat.update');
    Route::delete('/c/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');

    Route::post('/c/{conversation}/messages/{message}/edit', [TurnController::class, 'edit'])->name('messages.edit');
    Route::delete('/c/{conversation}/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');

    Route::put('/c/{conversation}/mode', [ChatController::class, 'mode'])->name('chat.mode');
    Route::get('/c/{conversation}/context', [ContextController::class, 'show'])->name('chat.context');
    Route::post('/c/{conversation}/compact', [ContextController::class, 'compact'])->name('chat.compact');

    Route::post('/turns', [TurnController::class, 'store'])->name('turns.store');
    Route::post('/c/{conversation}/retry', [TurnController::class, 'retry'])->name('turns.retry');
    Route::post('/c/{conversation}/resume', [TurnController::class, 'resume'])->name('turns.resume');
    Route::post('/turns/{turn}/stop', [TurnController::class, 'stop'])->whereUuid('turn')->name('turns.stop');

    Route::post('/uploads', [UploadController::class, 'store'])->name('uploads.store');
    Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');

    Route::get('/memories', [MemoryController::class, 'index'])->name('memories');
    Route::post('/memories', [MemoryController::class, 'store'])->name('memories.store');
    Route::patch('/memories/{memory}', [MemoryController::class, 'update'])->name('memories.update');
    Route::delete('/memories/{memory}', [MemoryController::class, 'destroy'])->name('memories.destroy');
    Route::post('/memory-changes/{change}/accept', [MemoryChangeController::class, 'accept'])->name('memory-changes.accept');
    Route::post('/memory-changes/{change}/cancel', [MemoryChangeController::class, 'cancel'])->name('memory-changes.cancel');

    Route::get('/skills', [SkillController::class, 'index'])->name('skills');
    Route::post('/skills', [SkillController::class, 'store'])->name('skills.store');
    Route::post('/skills/preview', [SkillImportController::class, 'preview'])->name('skills.preview');
    Route::post('/skills/download', [SkillImportController::class, 'download'])->name('skills.download');
    Route::get('/skills/{skill}/files/{file}', [SkillController::class, 'file'])->name('skills.files.show');
    Route::patch('/skills/{skill}', [SkillController::class, 'update'])->name('skills.update');
    Route::delete('/skills/{skill}', [SkillController::class, 'destroy'])->name('skills.destroy');

    Route::post('/skill-drafts/{draft}/save', [SkillDraftController::class, 'save'])->name('skill-drafts.save');
    Route::post('/skill-drafts/{draft}/discard', [SkillDraftController::class, 'discard'])->name('skill-drafts.discard');

    Route::post('/file-plans/{plan}/run', [FilePlanController::class, 'run'])->name('file-plans.run');
    Route::post('/file-plans/{plan}/decline', [FilePlanController::class, 'decline'])->name('file-plans.decline');
    Route::post('/file-plans/{plan}/undo', [FilePlanController::class, 'undo'])->name('file-plans.undo');

    Route::post('/commands/{command}/run', [CommandController::class, 'run'])->name('commands.run');
    Route::post('/commands/{command}/stop', [CommandController::class, 'stop'])->name('commands.stop');
    Route::post('/commands/{command}/decline', [CommandController::class, 'decline'])->name('commands.decline');
    Route::post('/commands/{command}/share', [CommandController::class, 'share'])->name('commands.share');

    Route::get('/tools', [ToolServerController::class, 'index'])->name('tools');
    Route::post('/tools', [ToolServerController::class, 'store'])->name('tools.store');
    Route::post('/tools/import', [ToolServerController::class, 'import'])->name('tools.import');
    Route::post('/tools/preview', [ToolServerController::class, 'preview'])->name('tools.preview');
    Route::post('/tools/install', [ToolServerController::class, 'install'])->name('tools.install');
    Route::patch('/tools/{server}', [ToolServerController::class, 'update'])->name('tools.update');
    Route::delete('/tools/{server}', [ToolServerController::class, 'destroy'])->name('tools.destroy');
    Route::post('/tools/{server}/connect', [ToolServerController::class, 'connect'])->name('tools.connect');
    Route::patch('/server-tools/{tool}', [ServerToolController::class, 'update'])->name('server-tools.update');

    Route::post('/tool-uses/{use}/run', [ToolUseController::class, 'run'])->name('tool-uses.run');
    Route::post('/tool-uses/{use}/stop', [ToolUseController::class, 'stop'])->name('tool-uses.stop');
    Route::post('/tool-uses/{use}/decline', [ToolUseController::class, 'decline'])->name('tool-uses.decline');

    Route::post('/browser-actions/{action}/run', [BrowserActionController::class, 'run'])->name('browser-actions.run');
    Route::post('/browser-actions/{action}/stop', [BrowserActionController::class, 'stop'])->name('browser-actions.stop');
    Route::post('/browser-actions/{action}/decline', [BrowserActionController::class, 'decline'])->name('browser-actions.decline');

    Route::post('/desktop-actions/{action}/run', [DesktopActionController::class, 'run'])->name('desktop-actions.run');
    Route::get('/desktop-actions/{action}/picture', [DesktopActionController::class, 'picture'])->name('desktop-actions.picture');
    Route::post('/desktop-actions/{action}/stop', [DesktopActionController::class, 'stop'])->name('desktop-actions.stop');
    Route::post('/desktop-actions/{action}/decline', [DesktopActionController::class, 'decline'])->name('desktop-actions.decline');

    Route::post('/permissions/{permission}/grant', [PermissionRequestController::class, 'grant'])->name('permissions.grant');
    Route::post('/permissions/{permission}/folder', [PermissionRequestController::class, 'folder'])->name('permissions.folder');
    Route::post('/permissions/{permission}/decline', [PermissionRequestController::class, 'decline'])->name('permissions.decline');

    Route::prefix('settings')->group(function () {
        Route::get('/', [ProviderController::class, 'index'])->name('settings');
        Route::get('/accounts/{driver}', [AccountController::class, 'show'])->name('accounts.show');
        Route::post('/accounts/{driver}/sign-in', [AccountController::class, 'signIn'])->name('accounts.sign-in');
        Route::get('/accounts/{driver}/usage', [AccountController::class, 'usage'])->name('accounts.usage');
        Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
        Route::post('/models/{model}/try', [ConnectionController::class, 'try'])->name('models.try');
        Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
        Route::patch('/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
        Route::delete('/providers/{provider}', [ProviderController::class, 'destroy'])->name('providers.destroy');
        Route::post('/providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test');
        Route::post('/providers/{provider}/fetch-models', [ProviderController::class, 'fetchModels'])->name('providers.fetch-models');
        Route::post('/providers/{provider}/describe', [ProviderController::class, 'describe'])->name('providers.describe');
        Route::post('/providers/{provider}/models', [ProviderModelController::class, 'store'])->name('models.store');
        Route::patch('/models/{model}', [ProviderModelController::class, 'update'])->name('models.update');
        Route::delete('/models/{model}', [ProviderModelController::class, 'destroy'])->name('models.destroy');
        Route::get('/computer', [FolderController::class, 'index'])->name('computer');
        Route::get('/folders/browse', [FolderController::class, 'browse'])->name('folders.browse');
        Route::post('/folders', [FolderController::class, 'store'])->name('folders.store');
        Route::patch('/folders/{folder}', [FolderController::class, 'update'])->name('folders.update');
        Route::delete('/folders/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');
        Route::put('/pc-access', [PcAccessController::class, 'update'])->name('pc-access.update');
        Route::put('/browser-access', [BrowserController::class, 'update'])->name('browser-access.update');
        Route::delete('/browser-sites/{site}', [BrowserController::class, 'revoke'])->name('browser-sites.destroy');
        Route::delete('/browser', [BrowserController::class, 'destroy'])->name('browser.destroy');
        Route::put('/desktop-access', [DesktopController::class, 'update'])->name('desktop-access.update');
        Route::put('/desktop-pictures', [DesktopController::class, 'pictures'])->name('desktop-pictures.update');
        Route::delete('/desktop-apps/{app}', [DesktopController::class, 'revoke'])->name('desktop-apps.destroy');
        Route::put('/command-access', [CommandAccessController::class, 'update'])->name('command-access.update');
    });

    Route::prefix('panel')->name('panel.')->group(function () {
        Route::get('/', [PanelController::class, 'index'])->name('overview');
        Route::get('/conversations', [PanelConversationController::class, 'index'])->name('conversations');
        Route::delete('/conversations', [PanelConversationController::class, 'destroy'])->name('conversations.destroy');
        Route::get('/files', [PanelFileController::class, 'index'])->name('files');
        Route::delete('/files', [PanelFileController::class, 'destroy'])->name('files.destroy');
        Route::get('/history', [PanelHistoryController::class, 'index'])->name('history');
        Route::get('/backup', [BackupController::class, 'index'])->name('backup');
        Route::post('/backup', [BackupController::class, 'store'])->name('backup.store');
        Route::post('/backup/preview', [BackupController::class, 'preview'])->name('backup.preview');
        Route::post('/backup/previous', [BackupController::class, 'revert'])->name('backup.revert');
        Route::delete('/backup/previous', [BackupController::class, 'destroy'])->name('backup.forget');
        Route::get('/backup/{id}/file', [BackupController::class, 'download'])->whereUuid('id')->name('backup.download');
        Route::post('/backup/{id}/restore', [BackupController::class, 'restore'])->whereUuid('id')->name('backup.restore');
        Route::get('/updates', [UpdateController::class, 'index'])->name('updates');
        Route::post('/updates', [UpdateController::class, 'store'])->name('updates.store');
        Route::post('/updates/check', [UpdateController::class, 'check'])->name('updates.check');
        Route::get('/updates/progress', [UpdateController::class, 'progress'])->name('updates.progress');
        Route::get('/account', [OwnerController::class, 'edit'])->name('account');
        Route::patch('/account/name', [OwnerController::class, 'updateName'])->name('account.name');
        Route::put('/account/password', [OwnerController::class, 'updatePassword'])->name('account.password');
    });
});
