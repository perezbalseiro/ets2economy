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
        public GameProfile(string folder, string name) { Folder = folder; Name = name; }
    }

    /// <summary>
    /// Perfil propio de la web en Documentos\Euro Truck Simulator 2\profiles.
    /// Regla: el cliente solo escribe en el perfil que creó él (lleva nuestra marca). Los demás perfiles no se abren ni se
    /// modifican, y steam_profiles ni se mira. Dentro del nuestro tampoco se pisan las partidas que guarde el jugador.
    /// </summary>
    public static class GameProfiles
    {
        public const string BaseName = "ETS2 Economy";
        private const string Marker = "ets2economy.txt";

        public static string DefaultRoot => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.MyDocuments), "Euro Truck Simulator 2");

        /// <summary>Acepta la carpeta del juego o directamente la de perfiles, que es la que se pide en la web.</summary>
        public static string NormalizeRoot(string path)
        {
            path = path.Trim().TrimEnd('\\', '/');
            string last = Path.GetFileName(path).ToLowerInvariant();
            return last == "profiles" || last == "steam_profiles" ? Path.GetDirectoryName(path) : path;
        }

        /// <summary>Devuelve el perfil de este jugador y, si no existe, lo crea. No toca ningún otro.</summary>
        public static GameProfile Ensure(string root, int playerId, string company, out bool created)
        {
            if (!Directory.Exists(root)) throw new DirectoryNotFoundException(root);
            string dir = Path.Combine(root, "profiles"), owner = playerId.ToString();
            Directory.CreateDirectory(dir);
            created = false;
            foreach (string d in Directory.GetDirectories(dir))
            {
                string? name = DecodeName(Path.GetFileName(d));
                if (name == null || Owner(d) != owner) continue;
                if (!File.Exists(Path.Combine(d, "profile.sii"))) { WriteProfile(d, name, company); created = true; }
                return new GameProfile(d, name);
            }
            // Si ya hay un perfil con ese nombre que no es nuestro, se usa otro nombre
            string free = BaseName;
            for (int n = 2; Taken(Path.Combine(dir, EncodeName(free))); n++) free = BaseName + " " + n;
            string folder = Path.Combine(dir, EncodeName(free));
            Directory.CreateDirectory(folder);
            File.WriteAllText(Path.Combine(folder, Marker), owner);
            WriteProfile(folder, free, company);
            created = true;
            return new GameProfile(folder, free);
        }

        /// <summary>Una carpeta vacía con nuestro nombre es de un intento que se quedó a medias: se aprovecha.</summary>
        private static bool Taken(string folder) => Directory.Exists(folder) && Directory.EnumerateFileSystemEntries(folder).Any();

        /// <summary>
        /// La protección contra ransomware de Windows no deja escribir en Documentos a programas que no conoce. Al bloquear,
        /// responde "archivo no encontrado" o "acceso denegado" aunque la carpeta exista.
        /// </summary>
        public static bool IsWriteBlocked(string root, Exception e) =>
            (e is FileNotFoundException || e is UnauthorizedAccessException) && Directory.Exists(root);

        private static string? Owner(string folder)
        {
            string f = Path.Combine(folder, Marker);
            return File.Exists(f) ? File.ReadAllText(f).Trim() : null;
        }

        /// <summary>
        /// Lo mínimo que guarda el juego al crear un perfil, en texto. Sin partidas: el juego empieza una nueva al entrar.
        /// No se copia nada de los perfiles del jugador, que llevan su sesión de World of Trucks.
        /// </summary>
        private static void WriteProfile(string folder, string name, string company)
        {
            long now = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
            string text = "SiiNunit\n{\nuser_profile : _nameless.1.0 {\n face: 1\n brand: volvo_fh16_2012\n map_path: \"/map/europe.mbd\"\n logo: logo_4\n"
                + $" company_name: {Quote(company)}\n male: true\n cached_experience: 0\n cached_distance: 0\n user_data: 0\n active_mods: 0\n version: 6\n"
                + $" online_user_name: \"\"\n online_password: \"\"\n profile_name: {Quote(name)}\n creation_time: {now}\n save_time: {now}\n}}\n\n}}\n";
            File.WriteAllText(Path.Combine(folder, "profile.sii"), text, new UTF8Encoding(false));
        }

        /// <summary>Texto entre comillas como lo escribe el juego: lo que no es ASCII va byte a byte como \xNN.</summary>
        public static string Quote(string s)
        {
            var r = new StringBuilder("\"");
            foreach (byte b in Encoding.UTF8.GetBytes(s))
            {
                if (b == '"' || b == '\\') r.Append('\\').Append((char)b);
                else if (b >= 0x20 && b < 0x7f) r.Append((char)b);
                else r.Append("\\x").Append(b.ToString("x2"));
            }
            return r.Append('"').ToString();
        }

        /// <summary>El juego nombra cada carpeta con el nombre del perfil en UTF-8 y hexadecimal.</summary>
        public static string EncodeName(string name) => BitConverter.ToString(Encoding.UTF8.GetBytes(name)).Replace("-", "");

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
            if (Owner(profile.Folder) == null) throw new InvalidOperationException("Ese perfil no lo creó ETS2 Economy");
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
