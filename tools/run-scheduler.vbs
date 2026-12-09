' Runs the Laravel scheduler (Google Sheet sync every 5 minutes) without opening a console window.
' Windows Task Scheduler starts this every minute; see README section 8.
Set fso = CreateObject("Scripting.FileSystemObject")
root = fso.GetParentFolderName(fso.GetParentFolderName(WScript.ScriptFullName))
php = "C:\xampp\php\php.exe"
CreateObject("WScript.Shell").Run """" & php & """ """ & root & "\artisan"" schedule:run", 0, False
