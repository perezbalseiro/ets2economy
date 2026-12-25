using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Reflection;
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

        /// <summary>Carpeta del juego según las bibliotecas de Steam, o null.</summary>
        public static string? Find()
        {
            string? steam = Registry.GetValue(@"HKEY_CURRENT_USER\Software\Valve\Steam", "SteamPath", null) as string;
            if (string.IsNullOrEmpty(steam)) return null;
            var libs = new List<string> { steam };
            string vdf = Path.Combine(steam, "steamapps", "libraryfolders.vdf");
            if (File.Exists(vdf)) libs.AddRange(ParseLibraries(File.ReadAllText(vdf)));
            return libs.Select(l => Path.Combine(l.Replace('/', Path.DirectorySeparatorChar), "steamapps", "common", "Euro Truck Simulator 2")).FirstOrDefault(IsGame);
        }

        public static IEnumerable<string> ParseLibraries(string vdf) =>
            Regex.Matches(vdf, "\"path\"\\s+\"((?:[^\"\\\\]|\\\\.)*)\"").Cast<Match>().Select(m => m.Groups[1].Value.Replace(@"\\", @"\"));

        public static bool IsGame(string dir) => File.Exists(Path.Combine(dir, "bin", "win_x64", "eurotrucks2.exe"));

        /// <summary>DLC instalados: Steam solo descarga los ficheros dlc_*.scs de los que tiene el jugador.</summary>
        public static List<string> DlcFiles(string game) => Directory.GetFiles(game, "dlc_*.scs").Select(Path.GetFileName).OrderBy(f => f, StringComparer.Ordinal).ToList();

        private static string PluginPath(string game) => Path.Combine(game, "bin", "win_x64", "plugins", PluginName);

        /// <summary>null: no está; false: hay otra versión; true: es la de este programa.</summary>
        public static bool? PluginState(string game)
        {
            string f = PluginPath(game);
            return File.Exists(f) ? File.ReadAllBytes(f).SequenceEqual(Resource("plugin.dll")) : null;
        }

        public static void InstallPlugin(string game)
        {
            Directory.CreateDirectory(Path.GetDirectoryName(PluginPath(game)));
            File.WriteAllBytes(PluginPath(game), Resource("plugin.dll"));
        }

        public static void RemovePlugin(string game) => File.Delete(PluginPath(game));

        public static byte[] Resource(string name)
        {
            using var s = Assembly.GetExecutingAssembly().GetManifestResourceStream(name);
            using var m = new MemoryStream();
            s.CopyTo(m);
            return m.ToArray();
        }
    }
}
