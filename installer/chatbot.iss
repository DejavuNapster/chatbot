; Pemasang Chatbot untuk Inno Setup 7. Dijalankan oleh buat-pemasang.ps1, yang mengisi Version, Content, dan Output.

#define DataFolder "{localappdata}\Chatbot\data"

[Setup]
; Jangan diganti. Nomor ini yang membuat versi baru dikenali sebagai pembaruan.
AppId={{6E0B6F0C-3E0B-4E0E-9C57-9A1B7F3D2C14}
AppName=Chatbot
AppVersion={#Version}
AppVerName=Chatbot {#Version}
VersionInfoVersion={#Version}
SetupArchitecture=x64
MinVersion=10.0.18362
PrivilegesRequired=lowest
DefaultDirName={autopf}\Chatbot
DisableProgramGroupPage=yes
; Nama ini dibuat Chatbot.exe selama berjalan.
AppMutex=ChatbotTerpasang
; Chatbot.exe memeriksa nama ini supaya tidak terbuka di tengah pemasangan.
SetupMutex=ChatbotPemasang
SetupIconFile={#Content}\app\public\favicon.ico
UninstallDisplayIcon={app}\Chatbot.exe
WizardStyle=modern
Compression=lzma2/max
SolidCompression=yes
OutputDir={#Output}
OutputBaseFilename=Chatbot-Setup-{#Version}

[Languages]
Name: "id"; MessagesFile: "Indonesian.isl"

[Messages]
SetupAppRunningError=%1 sedang berjalan.%n%nTutup dulu jendelanya, tunggu sebentar, lalu klik OK. Klik Batal untuk keluar.
UninstallAppRunningError=Chatbot sedang berjalan.%n%nTutup dulu jendela Chatbot, tunggu sebentar, lalu klik OK. Klik Batal untuk keluar.

[Tasks]
Name: "desktopicon"; Description: "Buat pintasan di Desktop"

[InstallDelete]
; Sisa versi lama tidak boleh tercampur dengan versi baru. Hanya kalau foldernya memang berisi Chatbot.
Type: filesandordirs; Name: "{app}\app"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\php"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\nginx"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\server"; Check: IsUpdate

[Files]
Source: "{#Content}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs
Source: "{#Runtime}"; DestName: "vc_redist.x64.exe"; Flags: dontcopy

[Icons]
Name: "{autoprograms}\Chatbot"; Filename: "{app}\Chatbot.exe"
Name: "{autoprograms}\Atur ulang sandi Chatbot"; Filename: "{app}\Chatbot.exe"; Parameters: "--reset-password"
Name: "{autodesktop}\Chatbot"; Filename: "{app}\Chatbot.exe"; Tasks: desktopicon

[Run]
Filename: "{app}\Chatbot.exe"; Parameters: "--dari-pemasang"; Description: "Buka Chatbot"; Flags: nowait postinstall skipifsilent
; Pembaruan dari dalam aplikasi berjalan tanpa halaman terakhir, jadi Chatbot dibuka lagi dari sini.
Filename: "{app}\Chatbot.exe"; Parameters: "--dari-pemasang"; Flags: nowait skipifnotsilent; Check: IsFromApp

[UninstallDelete]
Type: files; Name: "{app}\app\bootstrap\cache\*.php"

[Code]
const
  RuntimeKey = 'SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64';
  { PHP yang dibawa dibuat dengan versi 14.44, dan tidak bisa berjalan dengan yang lebih lama. }
  RuntimeMinor = 44;
  SuccessNeedsRestart = 3010;
  NewerAlreadyInstalled = 1638;

var
  DeleteData: Boolean;

function IsUpdate: Boolean;
begin
  Result := FileExists(ExpandConstant('{app}\Chatbot.exe'));
end;

{ Dikirim Chatbot.exe saat memperbarui dirinya. }
function IsFromApp: Boolean;
begin
  Result := ExpandConstant('{param:BUKA|0}') = '1';
end;

function HasRuntime: Boolean;
var
  Installed, Minor: Cardinal;
begin
  Result := RegQueryDWordValue(HKLM32, RuntimeKey, 'Installed', Installed) and (Installed = 1)
    and RegQueryDWordValue(HKLM32, RuntimeKey, 'Minor', Minor) and (Minor >= RuntimeMinor);

  if not Result then
    Result := RegQueryDWordValue(HKLM64, RuntimeKey, 'Installed', Installed) and (Installed = 1)
      and RegQueryDWordValue(HKLM64, RuntimeKey, 'Minor', Minor) and (Minor >= RuntimeMinor);
end;

{ Isi yang dikembalikan menghentikan pemasangan dan ditampilkan kepada pengguna. }
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Code: Integer;
begin
  Result := '';

  if HasRuntime then
    exit;

  ExtractTemporaryFile('vc_redist.x64.exe');

  if not ShellExec('runas', ExpandConstant('{tmp}\vc_redist.x64.exe'), '/install /quiet /norestart', '', SW_SHOW, ewWaitUntilTerminated, Code) then
    Result := 'Microsoft Visual C++ Redistributable belum terpasang, dan izinnya tidak diberikan. Jalankan lagi pemasang ini, lalu pilih Ya saat Windows meminta izin.'
  else if (Code <> 0) and (Code <> SuccessNeedsRestart) and (Code <> NewerAlreadyInstalled) then
    Result := 'Microsoft Visual C++ Redistributable gagal dipasang (kode ' + IntToStr(Code) + ').';
end;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
var
  Data: String;
begin
  Data := ExpandConstant('{#DataFolder}');

  if (CurUninstallStep = usUninstall) and DirExists(Data) then
    DeleteData := SuppressibleMsgBox('Hapus juga semua data Chatbot di PC ini?' + #13#10#13#10
      + 'Percakapan, ingatan, lampiran, skill, dan API key akan hilang selamanya. Pilih Tidak kalau Anda mungkin memasang Chatbot lagi.' + #13#10#13#10 + Data,
      mbConfirmation, MB_YESNO or MB_DEFBUTTON2, IDNO) = IDYES;

  if (CurUninstallStep = usPostUninstall) and DeleteData then
  begin
    if not DelTree(Data, True, True, True) then
      SuppressibleMsgBox('Sebagian data tidak bisa dihapus. Hapus sendiri folder ini: ' + Data, mbError, MB_OK, IDOK);

    { Hanya berhasil kalau foldernya kosong. }
    RemoveDir(ExtractFileDir(Data));
  end;
end;
