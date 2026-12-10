' Runs the Google Sheet sync once (php artisan asvi:sync-sheet --scheduled) without opening a console window.
' Windows Task Scheduler ("ASVI Sheet Sync") starts this at 1:00 AM and 1:00 PM.
' Output goes to storage\logs\sheet-sync-task.log.
Set fso = CreateObject("Scripting.FileSystemObject")
root = fso.GetParentFolderName(fso.GetParentFolderName(WScript.ScriptFullName))
php = "C:\xampp\php\php.exe"
logFile = root & "\storage\logs\sheet-sync-task.log"
Set shell = CreateObject("WScript.Shell")
shell.CurrentDirectory = root
cmd = "cmd.exe /c """"" & php & """ """ & root & "\artisan"" asvi:sync-sheet --scheduled >> """ & logFile & """ 2>&1"""
' Wait for the sync to finish so the task shows as running until it is done.
WScript.Quit shell.Run(cmd, 0, True)
