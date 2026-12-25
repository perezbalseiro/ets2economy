using System;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using System.Security.Cryptography;
using System.Text.RegularExpressions;
using System.Threading;

namespace Ets2Economy
{
    /// <summary>Mantiene el programa en la última versión publicada en la web. Con una antigua no se puede jugar.</summary>
    public static class Updater
    {
        private const string ReplaceArg = "--replace";

        public static string Version => Assembly.GetExecutingAssembly().GetName().Version.ToString(3);

        public static bool IsNewer(string published, string own) => new Version(published) > new Version(own);

        /// <summary>Descarga la versión publicada junto a la actual, la abre y deja a la nueva borrar la vieja.</summary>
        public static void Install(WebApi api, ClientRelease release)
        {
            string own = Assembly.GetExecutingAssembly().Location;
            string target = Save(Path.GetDirectoryName(own), release, api.Download(release.File));
            Process.Start(new ProcessStartInfo(target, ReplaceArg + " \"" + own + "\"") { UseShellExecute = false })?.Dispose();
        }

        public static string Save(string dir, ClientRelease release, byte[] exe)
        {
            if (!Regex.IsMatch(release.File, @"^ETS2Economy-\d+\.\d+\.\d+\.exe$")) throw new InvalidDataException(release.File);
            using (var sha = SHA256.Create())
            {
                if (!BitConverter.ToString(sha.ComputeHash(exe)).Replace("-", "").Equals(release.Sha256, StringComparison.OrdinalIgnoreCase))
                    throw new InvalidDataException(T.L("La descarga ha llegado incompleta.", "The download is incomplete."));
            }
            string target = Path.Combine(dir, release.File), part = target + ".part";
            File.WriteAllBytes(part, exe);
            File.Delete(target);
            File.Move(part, target);
            return target;
        }

        /// <summary>true si esta copia acaba de sustituir a otra: espera a que se cierre y la borra.</summary>
        public static bool FinishReplace(string[] args, Mutex mutex)
        {
            if (args.Length != 2 || args[0] != ReplaceArg) return false;
            try { mutex.WaitOne(15000); } catch (AbandonedMutexException) { }
            string old = args[1];
            if (!Regex.IsMatch(Path.GetFileName(old), @"^ETS2Economy.*\.exe$") || string.Equals(old, Assembly.GetExecutingAssembly().Location, StringComparison.OrdinalIgnoreCase)) return true;
            for (int i = 0; i < 10; i++)
            {
                try { File.Delete(old); break; }
                catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { Thread.Sleep(300); }
            }
            return true;
        }
    }

    public sealed class ClientRelease
    {
        public string Version { get; }
        public string File { get; }
        public string Sha256 { get; }
        public ClientRelease(string version, string file, string sha256) { Version = version; File = file; Sha256 = sha256; }
    }
}
