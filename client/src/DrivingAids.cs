using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Text;
using System.Text.RegularExpressions;

namespace Ets2Economy
{
    /// <summary>
    /// Quita del perfil de la web las ayudas que no tiene un camión de verdad: retrovisores en pantalla, paneles, consejos y vistas
    /// desde fuera. ETS2 las guarda en ficheros de texto que lee al entrar y reescribe al salir, así que se cambian con él cerrado.
    /// Solo se tocan líneas que ya están: las notificaciones y la carga y el guardado rápidos se quedan como estén.
    /// </summary>
    public static class DrivingAids
    {
        private static string Mirrors => T.L("retrovisores en pantalla", "on-screen mirrors");
        private static string Panels => T.L("paneles y navegador emergente", "widgets and pop-up navigation");
        private static string Hints => T.L("consejos", "hints");
        private static string Parking => T.L("aparcamiento automático", "automatic parking");
        private static string Outside => T.L("vistas exteriores", "outside views");

        /// <summary>Variables de config.cfg y el valor que las apaga.</summary>
        private static IEnumerable<(string name, string off, string aid)> Settings()
        {
            yield return ("g_mirrors", "0", Mirrors);
            yield return ("g_mirrors_keep_hidden", "1", Mirrors);
            yield return ("g_adviser", "0", Panels);
            yield return ("g_adviser_keep_hidden", "1", Panels);
            foreach (string w in new[] { "minimap", "job_info", "damage", "finances", "tachometer", "message", "indicators", "tourist_board", "bus_gmeter" }) yield return ("g_adviser_widget_" + w, "0", Panels);
            yield return ("g_show_tutorial_hints", "0", Hints);
            yield return ("g_desktop_tutorial", "0", Hints);
            yield return ("g_adviser_auto_parking", "0", Parking);
        }

        /// <summary>Funciones de controls.sii que se quedan sin tecla. cam1 (cabina) y cam5 (ventanilla) siguen.</summary>
        private static IEnumerable<(string name, string aid)> Controls()
        {
            yield return ("showmirrors", Mirrors);
            foreach (string c in new[] { "showhud", "advmouse", "advpage0", "advpage1", "advpage2", "advpage3", "advpagen", "advpagep", "advoptions" }) yield return (c, Panels);
            yield return ("quickpark", Parking);
            foreach (string c in new[] { "cam2", "cam3", "cam4", "cam6", "cam7", "cam8", "camcycle", "camdbg", "photo_mode" }) yield return (c, Outside);
        }

        private static IEnumerable<string> Configs(string home, GameProfile profile) => new[]
        {
            Path.Combine(home, "Euro Truck Simulator 2", "config.cfg"), Path.Combine(profile.Folder, "config.cfg"), Path.Combine(profile.Folder, "config_local.cfg"),
        }.Where(File.Exists);

        private static string ControlsFile(GameProfile profile) => Path.Combine(profile.Folder, "controls.sii");

        /// <summary>Apaga todas las ayudas. Con el juego cerrado.</summary>
        public static void Remove(string home, GameProfile profile)
        {
            if (!GameProfiles.IsOurs(profile)) return;
            foreach (string f in Configs(home, profile)) Rewrite(f, t => CleanConfig(t, null));
            if (File.Exists(ControlsFile(profile))) Rewrite(ControlsFile(profile), t => CleanControls(t, null));
        }

        /// <summary>Ayudas activadas, según lo último que ha guardado el juego.</summary>
        public static List<string> Active(string home, GameProfile profile)
        {
            var found = new List<string>();
            foreach (string f in Configs(home, profile)) CleanConfig(Read(f), found);
            if (File.Exists(ControlsFile(profile))) CleanControls(Read(ControlsFile(profile)), found);
            return found.Distinct().ToList();
        }

        /// <param name="found">Recibe las ayudas que estaban activadas.</param>
        public static string CleanConfig(string text, List<string>? found)
        {
            foreach (var (name, off, aid) in Settings())
            {
                text = Regex.Replace(text, "(?m)^(\\s*uset " + name + " \")([^\"\\r\\n]*)\"", m =>
                {
                    if (m.Groups[2].Value == off) return m.Value;
                    found?.Add(aid);
                    return m.Groups[1].Value + off + "\"";
                });
            }
            return text;
        }

        /// <param name="found">Recibe las ayudas que tenían alguna tecla.</param>
        public static string CleanControls(string text, List<string>? found)
        {
            foreach (var (name, aid) in Controls())
            {
                text = Regex.Replace(text, "(\"mix " + name + " `)([^`\\r\\n]*)(`\")", m =>
                {
                    // Así deja el juego una función sin tecla: solo con el dispositivo del SDK, o vacía si no la admite (camdbg)
                    string expression = m.Groups[2].Value.Trim(), sdk = "semantical." + name + "?0", none = expression.Contains(sdk) ? sdk : "";
                    if (expression == none) return m.Value;
                    found?.Add(aid);
                    return m.Groups[1].Value + none + m.Groups[3].Value;
                });
            }
            return text;
        }

        // Byte a byte: lo que no es ASCII en esos ficheros vuelve tal cual
        private static readonly Encoding Latin = Encoding.GetEncoding(28591);

        private static string Read(string file)
        {
            // El juego puede tenerlo abierto para escribir
            using var s = new FileStream(file, FileMode.Open, FileAccess.Read, FileShare.ReadWrite | FileShare.Delete);
            using var r = new StreamReader(s, Latin, false);
            return r.ReadToEnd();
        }

        private static void Rewrite(string file, System.Func<string, string> clean)
        {
            string text = Read(file), changed = clean(text);
            if (changed != text) File.WriteAllText(file, changed, Latin);
        }
    }
}
