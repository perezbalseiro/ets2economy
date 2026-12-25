using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;

namespace Ets2Economy
{
    public sealed class GameProfile
    {
        public string Folder { get; }
        public string Name { get; }
        /// <summary>Perfil en la nube de Steam: no se usa, porque Steam podría pisar o mezclar las partidas.</summary>
        public bool Cloud { get; }
        public GameProfile(string folder, string name, bool cloud) { Folder = folder; Name = name; Cloud = cloud; }
        public override string ToString() => Name;
    }

    /// <summary>
    /// Perfiles y partidas del juego en Documentos\Euro Truck Simulator 2.
    /// Regla: nunca se modifica ni se borra una partida del jugador; la de la web se escribe en una carpeta aparte.
    /// </summary>
    public static class GameProfiles
    {
        private const string Marker = "ets2economy.txt";

        public static string DefaultRoot => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.MyDocuments), "Euro Truck Simulator 2");

        /// <summary>Acepta la carpeta del juego o directamente la de perfiles, que es la que se pide en la web.</summary>
        public static string NormalizeRoot(string path)
        {
            path = path.Trim().TrimEnd('\\', '/');
            string last = Path.GetFileName(path).ToLowerInvariant();
            return last == "profiles" || last == "steam_profiles" ? Path.GetDirectoryName(path) : path;
        }

        public static List<GameProfile> List(string root)
        {
            var found = new List<GameProfile>();
            foreach (string kind in new[] { "profiles", "steam_profiles" })
            {
                string dir = Path.Combine(root, kind);
                if (!Directory.Exists(dir)) continue;
                foreach (string p in Directory.GetDirectories(dir))
                {
                    string? name = DecodeName(Path.GetFileName(p));
                    if (name != null) found.Add(new GameProfile(p, name, kind == "steam_profiles"));
                }
            }
            return found.OrderBy(p => p.Cloud).ThenBy(p => p.Name).ToList();
        }

        /// <summary>El juego nombra cada carpeta con el nombre del perfil en UTF-8 y hexadecimal.</summary>
        public static string? DecodeName(string hex)
        {
            if (hex.Length == 0 || hex.Length % 2 != 0 || !Regex.IsMatch(hex, "^[0-9A-Fa-f]+$")) return null;
            var b = new byte[hex.Length / 2];
            for (int i = 0; i < b.Length; i++) b[i] = Convert.ToByte(hex.Substring(i * 2, 2), 16);
            return Encoding.UTF8.GetString(b);
        }

        /// <summary>Partida guardada más reciente del perfil (manual, automática o la preparada por la web).</summary>
        public static string? LatestSave(GameProfile profile)
        {
            string dir = Path.Combine(profile.Folder, "save");
            if (!Directory.Exists(dir)) return null;
            return Directory.GetDirectories(dir)
                .Where(d => File.Exists(Path.Combine(d, "game.sii")) && File.Exists(Path.Combine(d, "info.sii")))
                .OrderByDescending(d => File.GetLastWriteTimeUtc(Path.Combine(d, "game.sii")))
                .FirstOrDefault();
        }

        /// <summary>Escribe la partida preparada y devuelve su carpeta.</summary>
        public static string WriteWebSave(GameProfile profile, string source, byte[] game, byte[] info)
        {
            if (profile.Cloud) throw new InvalidOperationException("Perfil en la nube de Steam");
            string target = WebSlot(profile);
            // Primero en una carpeta temporal: si algo falla a medias, el juego no ve una partida incompleta
            string tmp = Path.Combine(profile.Folder, "ets2economy.tmp");
            if (Directory.Exists(tmp)) Directory.Delete(tmp, true);
            Directory.CreateDirectory(tmp);
            File.WriteAllBytes(Path.Combine(tmp, "game.sii"), game);
            File.WriteAllBytes(Path.Combine(tmp, "info.sii"), info);
            foreach (string extra in new[] { "preview.tga", "preview.mat" })
            {
                string f = Path.Combine(source, extra);
                if (File.Exists(f)) File.Copy(f, Path.Combine(tmp, extra));
            }
            File.WriteAllText(Path.Combine(tmp, Marker), Hash(game));
            if (Directory.Exists(target)) Directory.Delete(target, true);
            Directory.Move(tmp, target);
            return target;
        }

        /// <summary>
        /// Carpeta para la partida de la web: la que escribimos la última vez si sigue intacta, o el siguiente número libre.
        /// Si el jugador guardó encima, el contenido ya no coincide con la marca y esa partida es suya.
        /// </summary>
        private static string WebSlot(GameProfile profile)
        {
            string dir = Path.Combine(profile.Folder, "save");
            foreach (string d in Directory.GetDirectories(dir))
            {
                string marker = Path.Combine(d, Marker), game = Path.Combine(d, "game.sii");
                if (File.Exists(marker) && File.Exists(game) && File.ReadAllText(marker) == Hash(File.ReadAllBytes(game))) return d;
            }
            int n = 1;
            while (Directory.Exists(Path.Combine(dir, n.ToString()))) n++;
            return Path.Combine(dir, n.ToString());
        }

        private static string Hash(byte[] data)
        {
            using var sha = SHA256.Create();
            return BitConverter.ToString(sha.ComputeHash(data)).Replace("-", "");
        }
    }

    /// <summary>Lleva la partida del juego a la web y trae de vuelta la misma partida con el estado de la web.</summary>
    public static class SaveSync
    {
        public static string Run(WebApi api, GameProfile profile, string source)
        {
            byte[] info = File.ReadAllBytes(Path.Combine(source, "info.sii"));
            byte[] game = File.ReadAllBytes(Path.Combine(source, "game.sii"));
            var reply = api.SendInfo(info);
            byte[] patched = api.SendSave(game);
            // Comprobación mínima antes de escribir: que sea un guardado de texto completo
            string head = Encoding.ASCII.GetString(patched, 0, Math.Min(8, patched.Length));
            string tail = Encoding.ASCII.GetString(patched, Math.Max(0, patched.Length - 4), Math.Min(4, patched.Length)).Trim();
            if (head != "SiiNunit" || !tail.EndsWith("}")) throw new ApiException(0, "La web devolvió una partida incompleta");
            byte[] newInfo = reply.TryGetValue("save_info", out var t) && t is string s ? new UTF8Encoding(false).GetBytes(s) : info;
            return GameProfiles.WriteWebSave(profile, source, patched, newInfo);
        }
    }
}
