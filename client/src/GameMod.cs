using System;
using System.IO;
using System.IO.Compression;
using System.Linq;
using System.Security.Cryptography;
using System.Text;

namespace Ets2Economy
{
    /// <summary>
    /// El mod quita del juego lo que contradice a la web (mod/README.md). Va en la carpeta de mods de nuestro -homedir y se activa solo
    /// en el perfil de la web: los perfiles normales ni lo ven.
    /// </summary>
    public static class GameMod
    {
        public const string Package = "ets2economy";
        /// <summary>Entrada de active_mods en profile.sii: fichero sin extensión y nombre visible.</summary>
        public const string Entry = Package + "|ETS2 Economy";

        // Clave pública del formato ScsC, la misma para todos los jugadores (web/src/Sii/SiiCrypto.php)
        private const string Key = "2a5fcb1791d22fb60245b3d8369ed0b2c27371563fbf1f3c9edf6b11825a5d0a";

        /// <summary>Copia el mod si falta o ha cambiado y lo activa en el perfil. Con el juego cerrado: si no, lo desharía al salir.</summary>
        public static void Install(string home, GameProfile profile, string company, byte[] mod)
        {
            string file = Path.Combine(home, "Euro Truck Simulator 2", "mod", Package + ".scs");
            Directory.CreateDirectory(Path.GetDirectoryName(file));
            if (!File.Exists(file) || !File.ReadAllBytes(file).SequenceEqual(mod)) File.WriteAllBytes(file, mod);
            string sii = Path.Combine(profile.Folder, "profile.sii");
            if (!IsActive(File.ReadAllBytes(sii))) GameProfiles.Rewrite(profile, company);
        }

        /// <summary>El juego guarda profile.sii cifrado y en binario; la entrada del mod se ve tal cual al descifrarlo.</summary>
        public static bool IsActive(byte[] profile)
        {
            try { return Encoding.UTF8.GetString(Decrypt(profile)).Contains(Package + "|"); }
            catch (Exception e) when (e is CryptographicException || e is InvalidDataException) { return false; }
        }

        private static byte[] Decrypt(byte[] data)
        {
            // "ScsC" + HMAC (32) + IV (16) + tamaño (4) + AES-256-CBC de un zlib
            if (data.Length < 56 || Encoding.ASCII.GetString(data, 0, 4) != "ScsC") return data;
            using var aes = Aes.Create();
            aes.Mode = CipherMode.CBC;
            aes.Padding = PaddingMode.None;
            aes.Key = Enumerable.Range(0, Key.Length / 2).Select(i => Convert.ToByte(Key.Substring(i * 2, 2), 16)).ToArray();
            aes.IV = data.Skip(36).Take(16).ToArray();
            using var decryptor = aes.CreateDecryptor();
            byte[] plain = decryptor.TransformFinalBlock(data, 56, data.Length - 56);
            using var zlib = new DeflateStream(new MemoryStream(plain, 2, plain.Length - 2), CompressionMode.Decompress);
            using var result = new MemoryStream();
            zlib.CopyTo(result);
            return result.ToArray();
        }
    }
}
