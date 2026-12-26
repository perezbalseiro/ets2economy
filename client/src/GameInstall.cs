using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using Microsoft.Win32;

namespace Ets2Economy
{
    /// <summary>Encuentra el juego instalado y copia el plugin en su carpeta de plugins.</summary>
    public static class GameInstall
    {
        private const string PluginName = "ets2economy.dll";

        public static bool IsRunning()
        {
            var p = Process.GetProcessesByName("eurotrucks2");
            foreach (var x in p) x.Dispose();
            return p.Length > 0;
        }

        /// <summary>
        /// Cierra el juego como el aspa de su ventana, así que guarda él mismo al salir. Llamar solo si es la partida de la web.
        /// </summary>
        /// <param name="force">No ha respondido: se termina el proceso. Solo con la partida ya guardada.</param>
        public static void Close(bool force)
        {
            foreach (var p in Process.GetProcessesByName("eurotrucks2"))
                using (p)
                    try { if (force) p.Kill(); else p.CloseMainWindow(); }
                    catch (Exception e) when (e is InvalidOperationException || e is System.ComponentModel.Win32Exception) { /* ya se estaba cerrando */ }
        }

        /// <summary>Ventana del juego, o cero.</summary>
        public static IntPtr Window()
        {
            var w = IntPtr.Zero;
            foreach (var p in Process.GetProcessesByName("eurotrucks2"))
                using (p)
                    try { if (w == IntPtr.Zero) w = p.MainWindowHandle; }
                    catch (InvalidOperationException) { /* se acaba de cerrar */ }
            return w;
        }

        /// <summary>Abre el juego por Steam con su carpeta de datos en <paramref name="home"/> en vez de en Documentos.</summary>
        public static void Launch(string home)
        {
            string? steam = Registry.GetValue(@"HKEY_CURRENT_USER\Software\Valve\Steam", "SteamExe", null) as string;
            if (string.IsNullOrEmpty(steam) || !File.Exists(steam)) throw new FileNotFoundException(T.L("No encuentro Steam.", "Steam was not found."));
            Process.Start(new ProcessStartInfo(steam, LaunchArguments(ShortPath(home))) { UseShellExecute = false })?.Dispose();
        }

        public static string LaunchArguments(string home) => $"-applaunch 227300 -nointro -homedir \"{home}\"";

        /// <summary>La ruta pasa por Steam antes de llegar al juego: si el usuario de Windows lleva espacios o tildes, va en formato corto.</summary>
        private static string ShortPath(string path)
        {
            if (path.All(c => c > ' ' && c < 127)) return path;
            var b = new StringBuilder(260);
            uint n = GetShortPathName(path, b, (uint)b.Capacity);
            return n > 0 && n < b.Capacity ? b.ToString() : path;
        }

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode)]
        private static extern uint GetShortPathName(string path, StringBuilder result, uint size);

        /// <summary>true: la partida abierta usa la carpeta de la web. El juego mantiene abierto su game.log.txt mientras funciona.</summary>
        public static bool IsWebGame(string home)
        {
            string log = Path.Combine(home, "Euro Truck Simulator 2", "game.log.txt");
            if (!File.Exists(log)) return false;
            try { using var f = new FileStream(log, FileMode.Open, FileAccess.Read, FileShare.None); return false; }
            catch (IOException) { return true; }
        }

        /// <summary>Carpeta del juego, o null: primero en las bibliotecas de Steam y, si no, donde Windows apunta lo que instala Steam.</summary>
        public static string? Find()
        {
            string? Key(string key, string name) => Registry.GetValue(key, name, null) as string;
            const string Uninstall = @"Microsoft\Windows\CurrentVersion\Uninstall\Steam App 227300";
            return Find(
                new[] { Key(@"HKEY_CURRENT_USER\Software\Valve\Steam", "SteamPath"), Key(@"HKEY_LOCAL_MACHINE\SOFTWARE\WOW6432Node\Valve\Steam", "InstallPath") },
                new[] { Key(@"HKEY_LOCAL_MACHINE\SOFTWARE\" + Uninstall, "InstallLocation"), Key(@"HKEY_LOCAL_MACHINE\SOFTWARE\WOW6432Node\" + Uninstall, "InstallLocation") });
        }

        /// <param name="steams">Carpetas donde puede estar Steam.</param>
        /// <param name="games">Carpetas donde puede estar el juego.</param>
        public static string? Find(IEnumerable<string?> steams, IEnumerable<string?> games)
        {
            var dirs = new List<string>();
            foreach (string? steam in steams)
            {
                if (string.IsNullOrEmpty(steam)) continue;
                var libs = new List<string> { steam! };
                string vdf = Path.Combine(steam, "steamapps", "libraryfolders.vdf");
                if (File.Exists(vdf)) libs.AddRange(ParseLibraries(File.ReadAllText(vdf)));
                dirs.AddRange(libs.Select(l => Path.Combine(l.Replace('/', Path.DirectorySeparatorChar), "steamapps", "common", "Euro Truck Simulator 2")));
            }
            dirs.AddRange(games.Where(g => !string.IsNullOrEmpty(g))!);
            return dirs.FirstOrDefault(IsGame);
        }

        public static IEnumerable<string> ParseLibraries(string vdf) =>
            Regex.Matches(vdf, "\"path\"\\s+\"((?:[^\"\\\\]|\\\\.)*)\"").Cast<Match>().Select(m => m.Groups[1].Value.Replace(@"\\", @"\"));

        public static bool IsGame(string dir) => File.Exists(Path.Combine(dir, "bin", "win_x64", "eurotrucks2.exe"));

        /// <summary>DLC instalados: Steam solo descarga los ficheros dlc_*.scs de los que tiene el jugador.</summary>
        public static List<string> DlcFiles(string game) => Directory.GetFiles(game, "dlc_*.scs").Select(Path.GetFileName).OrderBy(f => f, StringComparer.Ordinal).ToList();

        private static string PluginPath(string game) => Path.Combine(game, "bin", "win_x64", "plugins", PluginName);

        public static bool HasPlugin(string game) => File.Exists(PluginPath(game));

        public static void InstallPlugin(string game)
        {
            Directory.CreateDirectory(Path.GetDirectoryName(PluginPath(game)));
            File.WriteAllBytes(PluginPath(game), Resource("plugin.dll"));
        }

        /// <summary>También borra la copia que el plugin aparta al cargarse (.off).</summary>
        public static void RemovePlugin(string game)
        {
            if (!Directory.Exists(Path.GetDirectoryName(PluginPath(game)))) return;
            File.Delete(PluginPath(game));
            File.Delete(PluginPath(game) + ".off");
        }

        public static byte[] Resource(string name)
        {
            using var s = Assembly.GetExecutingAssembly().GetManifestResourceStream(name);
            using var m = new MemoryStream();
            s.CopyTo(m);
            return m.ToArray();
        }
    }
}
