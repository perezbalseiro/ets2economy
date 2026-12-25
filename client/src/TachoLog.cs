using System;
using System.Collections.Generic;
using System.IO;
using System.Text;
using System.Web.Script.Serialization;

namespace Ets2Economy
{
    /// <summary>
    /// Deja las infracciones y las horas de cada trabajo como un fichero más de telemetría. TelemetryReader los envía con los del
    /// plugin, así que tampoco se pierden sin conexión.
    /// </summary>
    public sealed class TachoLog
    {
        private readonly string _dir;
        private readonly string _profile;
        private string _session = "";
        private int _ended;
        private long _last;

        public TachoLog(string dir, string profile) { _dir = dir; _profile = profile; }

        /// <summary>Compara la lectura con la anterior y escribe lo que haya de nuevo.</summary>
        public void Update(LiveFrame f, Tachograph tacho, TachoStatus s)
        {
            var lines = new List<string>();
            foreach (var v in tacho.TakeNewFaults(s))
                lines.Add(Line("tacho_infringement", v.At, new Dictionary<string, object> { ["code"] = v.Code, ["text_es"] = v.Es, ["text_en"] = v.En }));
            bool ended = f.Session == _session && f.Ended > _ended;
            _session = f.Session;
            _ended = f.Ended;
            if (ended && tacho.EndJob(s) is var (drive, work, rest, faults))
                lines.Add(Line("tacho_summary", s.Now, new Dictionary<string, object> { ["drive_min"] = drive, ["work_min"] = work, ["rest_min"] = rest, ["infringements"] = faults }));
            else if (!ended && !f.Paused && f.Job != null) tacho.JobSeen(f.Job, f.GameTime);
            if (lines.Count > 0) Write(lines);
        }

        private string Line(string type, int minute, Dictionary<string, object> data)
        {
            var json = new JavaScriptSerializer();
            return "{\"type\":\"" + type + "\",\"game_time\":" + minute + ",\"profile\":" + json.Serialize(_profile) + ",\"data\":" + json.Serialize(data) + "}\n";
        }

        /// <summary>Un fichero nuevo cada vez: el nombre forma parte del identificador con el que la web evita repetidos.</summary>
        private void Write(List<string> lines)
        {
            _last = Math.Max(_last + 1, DateTimeOffset.UtcNow.ToUnixTimeMilliseconds());
            Directory.CreateDirectory(_dir);
            string name = Path.Combine(_dir, _last / 1000 + "-tacho" + _last % 1000);
            File.WriteAllText(name + ".tmp", string.Concat(lines), new UTF8Encoding(false));
            File.Move(name + ".tmp", name + ".jsonl");
        }
    }
}
