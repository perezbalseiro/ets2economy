using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Text;
using System.Web.Script.Serialization;

namespace Ets2Economy
{
    /// <summary>
    /// Lee los ficheros que escribe el plugin y los envía a la web. La posición enviada se guarda en un .pos junto al
    /// fichero, así que si no hay conexión o el programa estaba cerrado, continúa donde lo dejó.
    /// </summary>
    public sealed class TelemetryReader
    {
        private const int MaxEvents = 200;
        private const int MaxBytes = 256 * 1024;
        private readonly string _dir;
        private readonly string _own;

        /// <param name="profile">Perfil creado para la web: lo que se juegue con cualquier otro no se envía.</param>
        public TelemetryReader(string dir, string profile) { _dir = dir; _own = ProfileMark + new JavaScriptSerializer().Serialize(profile) + ",\"data\":"; }

        private const string ProfileMark = ",\"profile\":";

        public static string DefaultDir => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "ETS2Economy", "telemetry");

        /// <summary>Última muestra leída, en JSON, para enseñarla en la ventana.</summary>
        public string? LastSample { get; private set; }
        public int EventsSent { get; private set; }
        /// <summary>Trabajos entregados o cancelados que la web ya conoce.</summary>
        public int JobsEnded { get; private set; }
        /// <summary>Lo último leído era de otro perfil y se descartó.</summary>
        public bool OtherProfile { get; private set; }

        /// <summary>Envía lo pendiente.</summary>
        public void Pump(Action<string> send)
        {
            if (!Directory.Exists(_dir)) return;
            foreach (string file in Directory.GetFiles(_dir, "*.jsonl").OrderBy(f => f, StringComparer.Ordinal))
            {
                while (PumpFile(file, send)) { }
                DeleteIfFinished(file);
            }
        }

        /// <summary>Da por enviado lo pendiente: es de una partida anterior al reinicio de la cuenta.</summary>
        public static void Discard(string dir)
        {
            if (!Directory.Exists(dir)) return;
            foreach (string file in Directory.GetFiles(dir, "*.jsonl"))
            {
                File.WriteAllText(PosFile(file), new FileInfo(file).Length.ToString());
                DeleteIfFinished(file);
            }
        }

        /// <returns>true si queda más por leer en el fichero</returns>
        private bool PumpFile(string file, Action<string> send)
        {
            long pos = ReadPos(file);
            byte[] chunk;
            using (var f = new FileStream(file, FileMode.Open, FileAccess.Read, FileShare.ReadWrite | FileShare.Delete))
            {
                if (f.Length <= pos) return false;
                f.Seek(pos, SeekOrigin.Begin);
                chunk = new byte[Math.Min(MaxBytes, f.Length - pos)];
                int got = 0, n;
                while (got < chunk.Length && (n = f.Read(chunk, got, chunk.Length - got)) > 0) got += n;
                Array.Resize(ref chunk, got);
            }
            string name = Path.GetFileNameWithoutExtension(file);
            var events = new List<string>();
            string? sample = null;
            int start = 0;
            while (events.Count < MaxEvents)
            {
                int end = Array.IndexOf(chunk, (byte)'\n', start);
                if (end < 0) break; // línea a medio escribir: se leerá en la siguiente pasada
                string line = Encoding.UTF8.GetString(chunk, start, end - start).Trim();
                if (line.StartsWith("{\"type\":\"") && line.EndsWith("}"))
                {
                    OtherProfile = !line.Contains(_own);
                }
                else line = "";
                if (line != "" && !OtherProfile)
                {
                    // De las muestras solo interesa la última; los eventos van todos, con un identificador para no repetirlos
                    if (line.StartsWith("{\"type\":\"sample\"")) sample = line;
                    else events.Add("{\"uid\":\"" + name + ":" + (pos + start) + "\"," + line.Substring(1));
                }
                start = end + 1;
            }
            // Una línea que no cabe en un bloque entero está corrupta: se salta
            if (start == 0) { if (chunk.Length < MaxBytes) return false; start = chunk.Length; }
            if (events.Count > 0 || sample != null)
            {
                int count = events.Count;
                if (sample != null) { events.Add(sample); LastSample = sample; }
                try
                {
                    send("{\"events\":[" + string.Join(",", events) + "]}");
                    EventsSent += count;
                    JobsEnded += events.Count(e => e.Contains(",\"type\":\"job_delivered\"") || e.Contains(",\"type\":\"job_cancelled\""));
                }
                catch (ApiException e) when (e.Status == 400 || e.Status == 413 || e.Status == 422)
                {
                    // La web no lo aceptará nunca: reintentarlo bloquearía todo lo que viene detrás. Se aparta para revisarlo.
                    File.AppendAllText(Path.Combine(_dir, "rechazados.log"), DateTime.UtcNow.ToString("s") + " " + e.Message + "\r\n" + string.Join("\r\n", events) + "\r\n");
                }
            }
            File.WriteAllText(PosFile(file), (pos + start).ToString());
            return true;
        }

        private static string PosFile(string file) => file + ".pos";

        private static long ReadPos(string file)
        {
            return File.Exists(PosFile(file)) && long.TryParse(File.ReadAllText(PosFile(file)), out long n) && n >= 0 ? n : 0;
        }

        private static void DeleteIfFinished(string file)
        {
            try
            {
                // Abrirlo en exclusiva falla mientras el juego lo tenga abierto
                using (var f = new FileStream(file, FileMode.Open, FileAccess.ReadWrite, FileShare.None))
                {
                    if (f.Length > ReadPos(file)) return;
                }
                File.Delete(file);
                File.Delete(PosFile(file));
            }
            catch (IOException) { }
            catch (UnauthorizedAccessException) { }
        }
    }
}
