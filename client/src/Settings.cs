using System;
using System.Collections.Generic;
using System.IO;
using System.Security.Cryptography;
using System.Text;
using System.Web.Script.Serialization;

namespace Ets2Economy
{
    /// <summary>Ajustes en %LOCALAPPDATA%\ETS2Economy. El token va cifrado con la cuenta de Windows del usuario (DPAPI).</summary>
    public sealed class Settings
    {
        public string Url { get; set; } = WebApi.DefaultUrl;
        public string ProtectedToken { get; set; } = "";
        public string GameDir { get; set; } = "";
        /// <summary>Ventana del programa: "x,y,ancho,alto" y si estaba maximizada.</summary>
        public string TrackerBounds { get; set; } = "";
        public bool TrackerMaximized { get; set; }
        /// <summary>Tacógrafo sobre el juego: "x,y", tamaño y opacidad.</summary>
        public string OverlayPosition { get; set; } = "";
        public double OverlayScale { get; set; } = 1;
        public double OverlayOpacity { get; set; } = 0.9;
        /// <summary>Pantalla amarilla del tacógrafo en vez de la oscura.</summary>
        public bool OverlayLight { get; set; }
        /// <summary>Jugar con tacógrafo: sale solo al empezar cada trabajo.</summary>
        public bool TachoAuto { get; set; } = true;
        /// <summary>Instrucciones sobre el juego.</summary>
        public bool ShowGuide { get; set; } = true;
        public bool TachoSound { get; set; } = true;

        private static string FilePath => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "ETS2Economy", "settings.json");

        public static Settings Load()
        {
            try
            {
                if (File.Exists(FilePath)) return new JavaScriptSerializer().Deserialize<Settings>(File.ReadAllText(FilePath)) ?? new Settings();
            }
            catch (Exception e) when (e is IOException || e is ArgumentException || e is InvalidOperationException) { }
            return new Settings();
        }

        public void Save()
        {
            Directory.CreateDirectory(Path.GetDirectoryName(FilePath));
            File.WriteAllText(FilePath, new JavaScriptSerializer().Serialize(this));
        }

        public string GetToken()
        {
            if (ProtectedToken == "") return "";
            try { return Encoding.UTF8.GetString(ProtectedData.Unprotect(Convert.FromBase64String(ProtectedToken), null, DataProtectionScope.CurrentUser)); }
            catch (Exception e) when (e is CryptographicException || e is FormatException) { return ""; }
        }

        public void SetToken(string token)
        {
            ProtectedToken = token == "" ? "" : Convert.ToBase64String(ProtectedData.Protect(Encoding.UTF8.GetBytes(token), null, DataProtectionScope.CurrentUser));
        }
    }
}
