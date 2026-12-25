using System;
using System.Collections.Generic;
using System.IO;
using System.IO.Compression;
using System.Net;
using System.Text;
using System.Web.Script.Serialization;

namespace Ets2Economy
{
    /// <summary>La web rechazó la petición (Status) o no se pudo llegar a ella (Status 0).</summary>
    public sealed class ApiException : Exception
    {
        public int Status { get; }
        public ApiException(int status, string message) : base(message) { Status = status; }
    }

    /// <summary>API v1 de la web. Se identifica solo con el token del equipo, nunca con la contraseña.</summary>
    public sealed class WebApi
    {
        public const string DefaultUrl = "https://ets2economy.perezbalseiro.com";
        private readonly string _url;
        private readonly string _token;

        public WebApi(string url, string token)
        {
            var uri = new Uri(url);
            // El token no debe viajar sin cifrar; http solo para desarrollo en el propio equipo
            if (uri.Scheme != Uri.UriSchemeHttps && !uri.IsLoopback) throw new ArgumentException("La web tiene que ser https");
            _url = url.TrimEnd('/');
            _token = token.Trim();
        }

        /// <summary>Reinicio de la cuenta al que pertenece la partida. Si ya no es el actual, la web responde 409 y no guarda nada.</summary>
        public int? Career { get; set; }

        /// <summary>Versión publicada en la web, o null si la web no la da (todavía no hay ninguna publicada).</summary>
        public ClientRelease? Latest()
        {
            try
            {
                var r = Json(Send("GET", "/api/v1/client", null, null));
                return new ClientRelease((string)r["version"], (string)r["file"], (string)r["sha256"]);
            }
            catch (ApiException e) when (e.Status == 404) { return null; }
        }

        public byte[] Download(string file) => Send("GET", "/downloads/" + file, null, null);

        public Dictionary<string, object> Me() => Synced(Json(Send("GET", "/api/v1/me", null, null)));

        /// <summary>Huella de lo que la web impone a la partida, según su última respuesta. Vacía si aún no la ha dado.</summary>
        public string Sync { get; private set; } = "";

        private Dictionary<string, object> Synced(Dictionary<string, object> r)
        {
            if (r.TryGetValue("sync", out var s)) Sync = Convert.ToString(s);
            return r;
        }

        /// <summary>Envía los DLC instalados. Devuelve cuántos reconoce la web: maps y other.</summary>
        public Dictionary<string, object> SendDlcs(IEnumerable<string> files) => Json(Send("POST", "/api/v1/profile/dlcs",
            Encoding.UTF8.GetBytes(new JavaScriptSerializer().Serialize(new Dictionary<string, object> { ["files"] = files })), "application/json"));

        /// <summary>Paga la tasa del examen del CAP con el saldo de la web y devuelve la cuenta actualizada.</summary>
        public Dictionary<string, object> PayExam() => Synced(Json(Send("POST", "/api/v1/cap-exam", new byte[0], "application/json")));

        /// <summary>Envía info.sii y devuelve la ficha que acompañará a la partida preparada.</summary>
        public Dictionary<string, object> SendInfo(byte[] info) => Json(Send("POST", "/api/v1/profile/info", info, "application/octet-stream"));

        /// <summary>Envía game.sii y devuelve la misma partida con el estado de la web aplicado.</summary>
        public byte[] SendSave(byte[] save) => Send("POST", "/api/v1/profile/save", save, "application/octet-stream");

        public void SendEvents(string json) => Synced(Json(Send("POST", "/api/v1/telemetry", Encoding.UTF8.GetBytes(json), "application/json")));

        public static Dictionary<string, object> Json(byte[] body)
        {
            var js = new JavaScriptSerializer { MaxJsonLength = 32 * 1024 * 1024 };
            return js.Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(body));
        }

        private byte[] Send(string method, string path, byte[]? body, string? type)
        {
            var req = (HttpWebRequest)WebRequest.Create(_url + path);
            req.Method = method;
            req.UserAgent = "ETS2Economy-client";
            req.Accept = "application/json, text/plain";
            req.Timeout = req.ReadWriteTimeout = 60000;
            req.AllowAutoRedirect = false;
            req.AutomaticDecompression = DecompressionMethods.GZip;
            req.Headers["X-Client-Version"] = Updater.Version;
            if (Career != null) req.Headers["X-Career"] = Career.ToString();
            if (_token != "") req.Headers["Authorization"] = "Bearer " + _token;
            try
            {
                if (body != null)
                {
                    req.ContentType = type;
                    if (type == "application/octet-stream")
                    {
                        body = Gzip(body);
                        req.Headers["Content-Encoding"] = "gzip";
                    }
                    req.ContentLength = body.Length;
                    using var s = req.GetRequestStream();
                    s.Write(body, 0, body.Length);
                }
                using var res = (HttpWebResponse)req.GetResponse();
                if ((int)res.StatusCode >= 300) throw new ApiException((int)res.StatusCode, "HTTP " + (int)res.StatusCode);
                return Read(res);
            }
            catch (WebException e) when (e.Response is HttpWebResponse r)
            {
                using (r)
                {
                    string message = "HTTP " + (int)r.StatusCode;
                    try { if (Json(Read(r)).TryGetValue("error", out var m)) message = Convert.ToString(m); }
                    catch (Exception) { /* la respuesta no era JSON (p. ej. una página de error del hosting) */ }
                    throw new ApiException((int)r.StatusCode, message);
                }
            }
            catch (WebException e)
            {
                throw new ApiException(0, e.Message);
            }
            catch (IOException e)
            {
                throw new ApiException(0, e.Message);
            }
        }

        private static byte[] Read(HttpWebResponse r)
        {
            using var s = r.GetResponseStream();
            using var m = new MemoryStream();
            s.CopyTo(m);
            return m.ToArray();
        }

        private static byte[] Gzip(byte[] data)
        {
            using var m = new MemoryStream();
            using (var z = new GZipStream(m, CompressionMode.Compress, true)) z.Write(data, 0, data.Length);
            return m.ToArray();
        }
    }
}
