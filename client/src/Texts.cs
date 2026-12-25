using System.Globalization;

namespace Ets2Economy
{
    /// <summary>Textos en castellano o inglés según el idioma de Windows.</summary>
    public static class T
    {
        private static readonly bool Es = CultureInfo.CurrentUICulture.TwoLetterISOLanguageName is "es" or "ca" or "gl" or "eu";
        public static string L(string es, string en) => Es ? es : en;
    }
}
