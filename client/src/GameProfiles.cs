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
    /// El juego se abre con -homedir en una carpeta nuestra de %LOCALAPPDATA%, con su propio perfil. En Documentos solo se
    /// lee: así los perfiles del jugador quedan aparte y la protección contra ransomware de Windows, que no deja escribir
    /// ahí a programas que no conoce, no interviene. Dentro del nuestro tampoco se pisan las partidas que guarde el jugador.
    /// </summary>
    public static class GameProfiles
    {
        public const string BaseName = "ETS2 Economy";
        private const string Marker = "ets2economy.txt";

        /// <summary>Carpeta que recibe el juego en -homedir. La marca le dice al plugin que se está jugando con la web.</summary>
        public static string Home => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "ETS2Economy", "game");

        /// <summary>Carpeta normal del juego: solo se lee.</summary>
        public static string UserRoot => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.MyDocuments), GameFolder);

        private const string GameFolder = "Euro Truck Simulator 2";

        /// <summary>Acepta la carpeta del juego o directamente la de perfiles, que es la que se pide en la web.</summary>
        public static string NormalizeRoot(string path)
        {
            path = path.Trim().TrimEnd('\\', '/');
            string last = Path.GetFileName(path).ToLowerInvariant();
            return last == "profiles" || last == "steam_profiles" ? Path.GetDirectoryName(path) : path;
        }

        /// <summary>Dueño que se apunta en la marca del perfil. Al reiniciar la cuenta en la web, "career" sube y el perfil pasa a ser otro.</summary>
        public static string OwnerId(int playerId, int career) => career == 0 ? playerId.ToString() : playerId + "." + career;

        public static bool Exists(string home, string owner) => Find(Path.Combine(home, GameFolder, "profiles"), owner) != null;

        /// <summary>
        /// Aparta los perfiles que este jugador tenía antes de reiniciar la cuenta. No se borran: quedan en "ets2economy_old", fuera de
        /// donde mira el juego, y así el nuevo vuelve a ser el único que abre.
        /// </summary>
        public static bool Retire(string home, int playerId, int career)
        {
            string root = Path.Combine(home, GameFolder), dir = Path.Combine(root, "profiles"), old = Path.Combine(root, "ets2economy_old");
            if (!Directory.Exists(dir)) return false;
            bool any = false;
            foreach (string d in Directory.GetDirectories(dir))
            {
                string? owner = Owner(d);
                if (owner == null || owner == OwnerId(playerId, career) || owner.Split('.')[0] != playerId.ToString()) continue;
                Directory.CreateDirectory(old);
                int n = 1;
                while (Directory.Exists(Path.Combine(old, n.ToString()))) n++;
                Directory.Move(d, Path.Combine(old, n.ToString()));
                any = true;
            }
            return any;
        }

        /// <summary>Devuelve el perfil de este jugador y, si no existe, lo crea.</summary>
        /// <param name="owner">El de <see cref="OwnerId"/>.</param>
        /// <param name="userRoot">Carpeta normal del juego, de la que se copian los ajustes gráficos.</param>
        public static GameProfile Ensure(string home, string userRoot, string owner, string company, out bool created)
        {
            string root = Path.Combine(home, GameFolder), dir = Path.Combine(root, "profiles");
            Directory.CreateDirectory(dir);
            File.WriteAllText(Path.Combine(home, Marker), "");
            foreach (string f in new[] { "config.cfg", "global_controls.sii" })
            {
                string from = Path.Combine(userRoot, f), to = Path.Combine(root, f);
                if (File.Exists(from) && !File.Exists(to)) File.Copy(from, to);
            }
            Borderless(Path.Combine(root, "config.cfg"));
            created = false;
            var own = Find(dir, owner);
            if (own == null && Find(Path.Combine(userRoot, "profiles"), owner) is GameProfile old)
            {
                // Hasta la versión 0.1 el perfil se creaba en Documentos: se copia con sus partidas
                string tmp = Path.Combine(root, "ets2economy.tmp"), target = Path.Combine(dir, Path.GetFileName(old.Folder));
                if (Directory.Exists(tmp)) Directory.Delete(tmp, true);
                Copy(old.Folder, tmp);
                if (!Directory.Exists(target))
                {
                    Directory.Move(tmp, target);
                    own = new GameProfile(target, old.Name);
                }
            }
            if (own != null)
            {
                if (!File.Exists(Path.Combine(own.Folder, "profile.sii"))) { WriteProfile(own.Folder, own.Name, company); created = true; }
                return own;
            }
            // Si ya hay un perfil con ese nombre que no es de este jugador, se usa otro nombre
            string free = BaseName;
            for (int n = 2; Directory.Exists(Path.Combine(dir, EncodeName(free))); n++) free = BaseName + " " + n;
            string folder = Path.Combine(dir, EncodeName(free));
            Directory.CreateDirectory(folder);
            File.WriteAllText(Path.Combine(folder, Marker), owner);
            WriteProfile(folder, free, company);
            created = true;
            return new GameProfile(folder, free);
        }

        /// <summary>
        /// Pantalla completa sin bordes en la copia de la web: en exclusiva, Windows no enseña el tacógrafo sobre el juego.
        /// Se respeta a quien la haya elegido expresamente ("0"). Con el juego abierto no se toca: la reescribe al cerrarse.
        /// </summary>
        private static void Borderless(string config)
        {
            if (!File.Exists(config) || GameInstall.IsRunning()) return;
            string text = File.ReadAllText(config), changed = text.Replace("uset r_fullscreen_borderless \"-1\"", "uset r_fullscreen_borderless \"1\"");
            if (changed != text) File.WriteAllText(config, changed, new UTF8Encoding(false));
        }

        /// <summary>
        /// Vuelve a escribir profile.sii con el mod activado. Solo se pierden la foto y el logo elegidos dentro del juego: las partidas,
        /// los controles y los ajustes están en otros ficheros. Queda una copia del anterior.
        /// </summary>
        public static void Rewrite(GameProfile profile, string company)
        {
            if (Owner(profile.Folder) == null) throw new InvalidOperationException("Ese perfil no lo creó ETS2 Economy");
            string file = Path.Combine(profile.Folder, "profile.sii");
            if (File.Exists(file)) File.Copy(file, Path.Combine(profile.Folder, "profile.ets2economy.sii"), true);
            WriteProfile(profile.Folder, profile.Name, company);
        }

        private static GameProfile? Find(string dir, string owner)
        {
            if (!Directory.Exists(dir)) return null;
            foreach (string d in Directory.GetDirectories(dir))
            {
                if (DecodeName(Path.GetFileName(d)) is string name && Owner(d) == owner) return new GameProfile(d, name);
            }
            return null;
        }

        private static void Copy(string from, string to)
        {
            Directory.CreateDirectory(to);
            foreach (string f in Directory.GetFiles(from)) File.Copy(f, Path.Combine(to, Path.GetFileName(f)));
            foreach (string d in Directory.GetDirectories(from)) Copy(d, Path.Combine(to, Path.GetFileName(d)));
        }

        /// <summary>¿Lo creó el programa? En los demás no se escribe nunca.</summary>
        public static bool IsOurs(GameProfile profile) => Owner(profile.Folder) != null;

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
                + $" company_name: {Quote(company)}\n male: true\n cached_experience: 0\n cached_distance: 0\n user_data: 0\n active_mods: 1\n active_mods[0]: {Quote(GameMod.Entry)}\n version: 6\n"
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

        /// <summary>¿Ha guardado ya el juego alguna partida en este perfil? La que prepara el programa lleva su marca.</summary>
        public static bool Played(GameProfile profile)
        {
            string dir = Path.Combine(profile.Folder, "save");
            return Directory.Exists(dir) && Directory.GetDirectories(dir).Any(d => File.Exists(Path.Combine(d, "game.sii")) && !File.Exists(Path.Combine(d, Marker)));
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
        public static string WriteWebSave(GameProfile profile, string? source, byte[] game, byte[] info)
        {
            if (Owner(profile.Folder) == null) throw new InvalidOperationException("Ese perfil no lo creó ETS2 Economy");
            string target = WebSlot(profile);
            // Primero en una carpeta temporal: si algo falla a medias, el juego no ve una partida incompleta
            string tmp = Path.Combine(profile.Folder, "ets2economy.tmp");
            if (Directory.Exists(tmp)) Directory.Delete(tmp, true);
            Directory.CreateDirectory(tmp);
            File.WriteAllBytes(Path.Combine(tmp, "game.sii"), game);
            File.WriteAllBytes(Path.Combine(tmp, "info.sii"), info);
            foreach (string extra in source == null ? new string[0] : new[] { "preview.tga", "preview.mat" })
            {
                string f = Path.Combine(source!, extra);
                if (File.Exists(f)) File.Copy(f, Path.Combine(tmp, extra));
            }
            File.WriteAllText(Path.Combine(tmp, Marker), Hash(game));
            if (Directory.Exists(target)) Directory.Delete(target, true);
            Directory.Move(tmp, target);
            return target;
        }

        /// <summary>Copia la partida preparada al hueco del guardado rápido, que es el que abre la carga rápida.</summary>
        public static void WriteQuickSave(GameProfile profile, string source)
        {
            if (Owner(profile.Folder) == null) throw new InvalidOperationException("Ese perfil no lo creó ETS2 Economy");
            string target = Path.Combine(profile.Folder, "save", "quicksave"), tmp = Path.Combine(profile.Folder, "ets2economy.tmp");
            if (Directory.Exists(tmp)) Directory.Delete(tmp, true);
            Copy(source, tmp);
            File.Delete(Path.Combine(tmp, Marker)); // la marca es solo del hueco de la web
            if (Directory.Exists(target)) Directory.Delete(target, true);
            Directory.Move(tmp, target);
        }

        private const string SyncFile = "ets2economy.sync";

        /// <summary>Huella de los valores de la web que lleva la última partida preparada (la da la web en "sync").</summary>
        public static string Applied(GameProfile profile)
        {
            string f = Path.Combine(profile.Folder, SyncFile);
            return File.Exists(f) ? File.ReadAllText(f) : "";
        }

        public static void SetApplied(GameProfile profile, string sync) => File.WriteAllText(Path.Combine(profile.Folder, SyncFile), sync);

        /// <summary>
        /// Carpeta para la partida de la web: la que escribimos la última vez si sigue intacta, o el siguiente número libre.
        /// Si el jugador guardó encima, el contenido ya no coincide con la marca y esa partida es suya.
        /// </summary>
        private static string WebSlot(GameProfile profile)
        {
            string dir = Path.Combine(profile.Folder, "save");
            Directory.CreateDirectory(dir);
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
        public static string Run(WebApi api, GameProfile profile, string source) => Run(api, profile, source, false)!;

        /// <param name="idle">Con el juego abierto: solo vale un guardado sin trabajo en curso; si lo tiene, devuelve null y no escribe nada.</param>
        public static string? Run(WebApi api, GameProfile profile, string source, bool idle)
        {
            // Antes de enviar la partida: si la web cambia entre medias, la huella no coincidirá y se repetirá
            api.Me();
            string sync = api.Sync;
            byte[] info = File.ReadAllBytes(Path.Combine(source, "info.sii"));
            byte[] game = File.ReadAllBytes(Path.Combine(source, "game.sii"));
            var reply = api.SendInfo(info);
            byte[] patched = api.SendSave(game);
            // Comprobación mínima antes de escribir: que sea un guardado de texto completo
            string head = Encoding.ASCII.GetString(patched, 0, Math.Min(8, patched.Length));
            string tail = Encoding.ASCII.GetString(patched, Math.Max(0, patched.Length - 4), Math.Min(4, patched.Length)).Trim();
            if (head != "SiiNunit" || !tail.EndsWith("}")) throw new ApiException(0, "La web devolvió una partida incompleta");
            if (idle && !Encoding.UTF8.GetString(patched).Contains(" current_job: null")) return null;
            byte[] newInfo = reply.TryGetValue("save_info", out var t) && t is string s ? new UTF8Encoding(false).GetBytes(s) : info;
            string saved = GameProfiles.WriteWebSave(profile, source, patched, newInfo);
            GameProfiles.SetApplied(profile, sync);
            return saved;
        }
    }
}
