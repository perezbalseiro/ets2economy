using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Text;
using Ets2Economy;

/// <summary>
/// Pruebas del cliente sin dependencias. Con ETS2E_TEST_URL y ETS2E_TEST_TOKEN hace además el recorrido completo
/// contra una web real: partida de ida y vuelta y telemetría.
/// </summary>
public static class Tests
{
    private static int _run, _failed;

    private static void Check(bool ok, string what)
    {
        _run++;
        if (ok) return;
        _failed++;
        Console.WriteLine("FALLO: " + what);
    }

    private static string Hex(string s) => BitConverter.ToString(Encoding.UTF8.GetBytes(s)).Replace("-", "");

    public static int Main()
    {
        string tmp = Path.Combine(Path.GetTempPath(), "ets2e-" + Guid.NewGuid().ToString("N"));
        Directory.CreateDirectory(tmp);
        try
        {
            Profiles(Path.Combine(tmp, "docs"));
            Telemetry(Path.Combine(tmp, "tel"));
            Install(Path.Combine(tmp, "game"));
            Update(Path.Combine(tmp, "upd"));
            string? url = Environment.GetEnvironmentVariable("ETS2E_TEST_URL");
            if (!string.IsNullOrEmpty(url)) EndToEnd(tmp, new WebApi(url, Environment.GetEnvironmentVariable("ETS2E_TEST_TOKEN") ?? ""));
        }
        finally { Directory.Delete(tmp, true); }
        Console.WriteLine($"{_run - _failed}/{_run} tests OK");
        return _failed == 0 ? 0 : 1;
    }

    private static string MakeSave(string profile, string slot, string game, DateTime when)
    {
        string d = Path.Combine(profile, "save", slot);
        Directory.CreateDirectory(d);
        File.WriteAllText(Path.Combine(d, "game.sii"), game);
        File.WriteAllText(Path.Combine(d, "info.sii"), "SiiNunit\n{\nsave_container : _nameless.1 {\n name: \"\"\n file_time: 1\n info_money_account: 9\n dependencies: 1\n dependencies[0]: \"dlc|eut2_iberia|DLC - Iberia\"\n}\n\n}\n");
        File.SetLastWriteTimeUtc(Path.Combine(d, "game.sii"), when);
        return d;
    }

    /// <summary>Contenido de toda una carpeta, para comprobar que nadie la ha tocado.</summary>
    private static string Snapshot(string dir) => string.Join("\n", Directory.GetFiles(dir, "*", SearchOption.AllDirectories).OrderBy(f => f, StringComparer.Ordinal)
        .Select(f => f + "|" + File.GetLastWriteTimeUtc(f).Ticks + "|" + Convert.ToBase64String(File.ReadAllBytes(f))));

    private static void Profiles(string root)
    {
        bool threw;
        string home = root + "-web";
        string mine = Path.Combine(root, "profiles", Hex("Camión Ñ")), cloud = Path.Combine(root, "steam_profiles", Hex("Nube"));
        string same = Path.Combine(root, "profiles", Hex("ETS2 Economy"));
        foreach (string d in new[] { mine, cloud, same })
        {
            MakeSave(d, "autosave", "del jugador", DateTime.UtcNow);
            File.WriteAllText(Path.Combine(d, "profile.sii"), "perfil del jugador");
        }
        string before = Snapshot(mine) + Snapshot(cloud) + Snapshot(same);

        File.WriteAllText(Path.Combine(root, "config.cfg"), "gráficos");
        before += Snapshot(root);

        var profile = GameProfiles.Ensure(home, root, "7", "José \"T\"", out bool created);
        Check(created && profile.Folder == Path.Combine(home, "Euro Truck Simulator 2", "profiles", Hex("ETS2 Economy")), "perfil: crea uno propio fuera de la carpeta del jugador");
        string sii = File.ReadAllText(Path.Combine(profile.Folder, "profile.sii"));
        Check(sii.Contains(" profile_name: \"ETS2 Economy\"\n") && sii.Contains(" company_name: \"Jos\\xc3\\xa9 \\\"T\\\"\"\n"), "perfil: contenido y escapes");
        Check(File.ReadAllText(Path.Combine(home, "Euro Truck Simulator 2", "config.cfg")) == "gráficos" && File.Exists(Path.Combine(home, "ets2economy.txt")), "perfil: copia los ajustes y deja la marca del plugin");
        Check(GameProfiles.Ensure(home, root, "7", "X", out created).Folder == profile.Folder && !created, "perfil: la segunda vez usa el mismo");
        Check(GameProfiles.Ensure(home, root, "8", "Y", out created).Name == "ETS2 Economy 2" && created, "perfil: otra cuenta, otro perfil");
        Check(GameProfiles.Ensure(home + "2", root + "-no", "7", "X", out created).Name == "ETS2 Economy" && created, "perfil: funciona sin haber abierto nunca el juego");

        string old = Path.Combine(root + "-old", "profiles", Hex("ETS2 Economy"));
        MakeSave(old, "1", "de la 0.1", DateTime.UtcNow);
        File.WriteAllText(Path.Combine(old, "ets2economy.txt"), "7");
        File.WriteAllText(Path.Combine(old, "profile.sii"), "antiguo");
        string oldBefore = Snapshot(old);
        var moved = GameProfiles.Ensure(home + "3", root + "-old", "7", "X", out created);
        Check(!created && File.ReadAllText(Path.Combine(moved.Folder, "save", "1", "game.sii")) == "de la 0.1" && Snapshot(old) == oldBefore, "perfil: copia el que la versión 0.1 creó en Documentos");
        StartSave.Write(moved, new Dictionary<string, object> { ["hq_city"] = "valencia", ["money"] = 4000, ["skills"] = new Dictionary<string, object> { ["adr"] = 3 } });
        string start = File.ReadAllText(Path.Combine(GameProfiles.LatestSave(moved)!, "game.sii"));
        Check(Path.GetFileName(GameProfiles.LatestSave(moved)) == "2" && start.Contains(" hq_city: valencia\n") && start.Contains(" money_account: 4000\n") && start.Contains(" adr: 3\n")
            && start.Contains(" new_game: false\n") && !start.Contains("{hq}") && !System.Text.RegularExpressions.Regex.IsMatch(start, "\\{[a-z_]+\\}"), "partida inicial: ciudad, dinero y carnets de la web");
        Check(GameInstall.LaunchArguments(@"C:\x") == "-applaunch 227300 -nointro -homedir \"C:\\x\"", "juego: argumentos de Steam");
        Check(GameProfiles.NormalizeRoot(Path.Combine(root, "profiles") + Path.DirectorySeparatorChar) == root, "perfiles: acepta la carpeta profiles");
        Check(GameProfiles.LatestSave(profile) == null, "partida: perfil sin partidas");
        string p = profile.Folder;

        // Reinicio de la cuenta: el perfil anterior se aparta entero y el nuevo conserva el nombre
        string reset = home + "4", owner = GameProfiles.OwnerId(7, 2);
        var first = GameProfiles.Ensure(reset, root + "-no", GameProfiles.OwnerId(7, 0), "X", out _);
        var other = GameProfiles.Ensure(reset, root + "-no", "77", "Z", out _);
        MakeSave(first.Folder, "1", "antes del reinicio", DateTime.UtcNow);
        Check(!GameProfiles.Retire(reset, 7, 0) && GameProfiles.Exists(reset, "7") && !GameProfiles.Exists(reset, owner), "reinicio: sin cambios si no lo hay");
        Check(GameProfiles.Retire(reset, 7, 2) && !GameProfiles.Retire(reset, 7, 2) && Directory.Exists(other.Folder), "reinicio: aparta solo el de esta cuenta");
        var again = GameProfiles.Ensure(reset, root + "-no", owner, "X", out created);
        Check(created && again.Name == "ETS2 Economy" && GameProfiles.LatestSave(again) == null, "reinicio: perfil nuevo y vacío");
        Check(File.ReadAllText(Path.Combine(reset, "Euro Truck Simulator 2", "ets2economy_old", "1", "save", "1", "game.sii")) == "antes del reinicio", "reinicio: la partida anterior no se borra");

        var t = DateTime.UtcNow.AddHours(-2);
        string one = MakeSave(p, "1", "manual", t);
        string auto = MakeSave(p, "autosave", "auto", t.AddMinutes(5));
        Check(GameProfiles.LatestSave(profile) == auto, "partida: usa la más reciente");

        byte[] game = Encoding.ASCII.GetBytes("web 1"), info = Encoding.ASCII.GetBytes("info");
        string a = GameProfiles.WriteWebSave(profile, auto, game, info);
        Check(Path.GetFileName(a) == "2", "partida web: primer número libre");
        Check(GameProfiles.WriteWebSave(profile, auto, Encoding.ASCII.GetBytes("web 2"), info) == a, "partida web: reutiliza su carpeta");
        Check(File.ReadAllText(Path.Combine(a, "game.sii")) == "web 2", "partida web: contenido nuevo");
        File.WriteAllText(Path.Combine(a, "game.sii"), "el jugador guardó encima");
        string b = GameProfiles.WriteWebSave(profile, auto, game, info);
        Check(b != a && File.ReadAllText(Path.Combine(a, "game.sii")).StartsWith("el jugador"), "partida web: no pisa lo que guardó el jugador");
        Check(File.ReadAllText(Path.Combine(one, "game.sii")) == "manual" && File.ReadAllText(Path.Combine(auto, "game.sii")) == "auto", "partida web: las demás intactas");
        threw = false;
        try { GameProfiles.WriteWebSave(new GameProfile(mine, "Camión Ñ"), auto, game, info); } catch (InvalidOperationException) { threw = true; }
        Check(threw, "partida web: se niega a escribir en un perfil que no es nuestro");
        Check(before == Snapshot(mine) + Snapshot(cloud) + Snapshot(same) + Snapshot(root), "perfiles del jugador: idénticos byte a byte");
    }

    private static void Telemetry(string dir)
    {
        Directory.CreateDirectory(dir);
        string pending = Path.Combine(dir, "reinicio");
        Directory.CreateDirectory(pending);
        File.WriteAllText(Path.Combine(pending, "1-1.jsonl"), "{\"type\":\"tollgate\",\"game_time\":5,\"profile\":\"ETS2 Economy\",\"data\":{}}\n");
        TelemetryReader.Discard(pending);
        new TelemetryReader(pending, "ETS2 Economy").Pump(_ => Check(false, "reinicio: lo pendiente no se envía"));
        Check(Directory.GetFiles(pending).Length == 0, "reinicio: descarta la telemetría pendiente");
        string file = Path.Combine(dir, "100-1.jsonl");
        const string S = "{\"type\":\"sample\",\"game_time\":5,\"profile\":\"ETS2 Economy\",\"data\":{\"speed_kmh\":1}}\n", E = "{\"type\":\"tollgate\",\"game_time\":5,\"profile\":\"ETS2 Economy\",\"data\":{\"pay.amount\":3}}\n";
        var r = new TelemetryReader(dir, "ETS2 Economy");
        var sent = new List<string>();
        using (var w = new FileStream(file, FileMode.Create, FileAccess.Write, FileShare.Read))
        {
            void Write(string s) { var b = Encoding.UTF8.GetBytes(s); w.Write(b, 0, b.Length); w.Flush(); }
            Write(S + E + S + E.Substring(0, 20));
            r.Pump(sent.Add);
            Check(sent.Count == 1 && sent[0].Split(new[] { "sample" }, StringSplitOptions.None).Length == 2, "telemetría: solo la última muestra");
            Check(sent[0].Contains("\"uid\":\"100-1:" + S.Length + "\""), "telemetría: uid por posición");
            r.Pump(sent.Add);
            Check(sent.Count == 1, "telemetría: espera a que la línea esté completa");
            Write(E.Substring(20));
            bool threw = false;
            try { r.Pump(_ => throw new ApiException(0, "sin red")); } catch (ApiException) { threw = true; }
            r.Pump(sent.Add);
            Check(threw && sent.Count == 2 && r.EventsSent == 2, "telemetría: sin red no se pierde nada");
        }
        r.Pump(sent.Add);
        Check(!File.Exists(file) && !File.Exists(file + ".pos"), "telemetría: borra el fichero terminado");

        File.WriteAllText(file, E);
        r.Pump(_ => throw new ApiException(422, "no válido"));
        Check(!File.Exists(file) && File.ReadAllText(Path.Combine(dir, "rechazados.log")).Contains("tollgate"), "telemetría: aparta lo que la web rechaza");

        File.WriteAllText(file, E);
        r.Pump(sent.Add);
        sent.RemoveAt(2);
        File.WriteAllText(file, (S + E).Replace("ETS2 Economy", "Pérez Balseiro") + E.Replace("ETS2 Economy", ""));
        r.Pump(sent.Add);
        Check(!File.Exists(file) && sent.Count == 2 && r.OtherProfile, "telemetría: no envía lo de otros perfiles");

        File.WriteAllText(file, string.Concat(Enumerable.Repeat(E, 450)));
        r.Pump(sent.Add);
        Check(sent.Count == 5, "telemetría: lotes de 200");
    }

    private static void Install(string game)
    {
        Directory.CreateDirectory(Path.Combine(game, "bin", "win_x64"));
        Check(!GameInstall.IsGame(game), "juego: carpeta sin ejecutable");
        File.WriteAllText(Path.Combine(game, "bin", "win_x64", "eurotrucks2.exe"), "");
        Check(GameInstall.IsGame(game) && !GameInstall.HasPlugin(game), "juego: detectado, sin plugin");
        foreach (string f in new[] { "dlc_iberia.scs", "dlc_balkan_e.scs", "base.scs" }) File.WriteAllText(Path.Combine(game, f), "");
        Check(string.Join(",", GameInstall.DlcFiles(game)) == "dlc_balkan_e.scs,dlc_iberia.scs", "juego: DLC instalados");
        GameInstall.RemovePlugin(game);
        GameInstall.InstallPlugin(game);
        string dll = Path.Combine(game, "bin", "win_x64", "plugins", "ets2economy.dll");
        Check(GameInstall.HasPlugin(game) && File.Exists(dll), "plugin: puesto");
        File.WriteAllText(dll + ".off", "");
        GameInstall.RemovePlugin(game);
        Check(!GameInstall.HasPlugin(game) && !File.Exists(dll + ".off"), "plugin: quitado, también la copia apartada");
        var libs = GameInstall.ParseLibraries("\"libraryfolders\"\n{\n \"0\"\n {\n  \"path\"\t\t\"E:\\\\Steam\"\n }\n}").ToList();
        Check(libs.Count == 1 && libs[0] == @"E:\Steam", "steam: lee libraryfolders.vdf");
    }

    private static void Update(string dir)
    {
        Directory.CreateDirectory(dir);
        Check(Updater.IsNewer("0.10.0", "0.9.9") && !Updater.IsNewer("0.4.0", "0.4.0") && !Updater.IsNewer("0.3.9", "0.4.0"), "versión: compara por números");
        byte[] exe = Encoding.ASCII.GetBytes("programa");
        using var sha = System.Security.Cryptography.SHA256.Create();
        string hash = BitConverter.ToString(sha.ComputeHash(exe)).Replace("-", "").ToLowerInvariant();
        string saved = Updater.Save(dir, new ClientRelease("9.9.9", "ETS2Economy-9.9.9.exe", hash), exe);
        Check(File.ReadAllText(saved) == "programa" && Directory.GetFiles(dir).Length == 1, "versión: guarda la nueva");
        string old = Path.Combine(dir, "ETS2Economy-0.4.0.exe"), other = Path.Combine(dir, "otro.exe");
        File.WriteAllText(old, "");
        File.WriteAllText(other, "");
        using (var mutex = new System.Threading.Mutex())
        {
            Check(!Updater.FinishReplace(new string[0], mutex) && Updater.FinishReplace(new[] { "--replace", old }, mutex) && Updater.FinishReplace(new[] { "--replace", other }, mutex), "versión: reconoce la sustitución");
            Check(!File.Exists(old) && File.Exists(other), "versión: borra solo la copia antigua");
        }
        foreach (var bad in new[] { new ClientRelease("9.9.9", "ETS2Economy-9.9.9.exe", "00"), new ClientRelease("9.9.9", "../ETS2Economy-9.9.9.exe", hash) })
        {
            bool threw = false;
            try { Updater.Save(dir, bad, exe); } catch (InvalidDataException) { threw = true; }
            Check(threw, "versión: rechaza una descarga alterada o con otra ruta");
        }
    }

    /// <summary>El examen del CAP se resuelve con la siguiente entrega. El primero lo paga el programa; los demás, ETS2E_TEST_EXAM, una orden que añade el dinero y lo deja en curso.</summary>
    private static void Exams(WebApi api)
    {
        string? pay = Environment.GetEnvironmentVariable("ETS2E_TEST_EXAM");
        if (string.IsNullOrEmpty(pay)) return;
        int n = 0;
        void Send(string type, string data) => api.SendEvents("{\"events\":[{\"uid\":\"examen-" + Guid.NewGuid().ToString("N") + ":" + n++ + "\",\"type\":\"" + type + "\",\"game_time\":700,\"data\":{" + data + "}}]}");
        void Pay() { using var p = System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo("php", pay) { UseShellExecute = false }); p!.WaitForExit(); }
        string Cap() => (string)api.Me()["cap"];
        const string Start = "\"cargo.id\":\"apples\"", Crash = "\"fine.offence\":\"crash\",\"fine.amount\":400";
        string Done(string damage) => "\"cargo.damage\":" + damage + ",\"distance.km\":120.4,\"source.city.id\":\"valencia\",\"destination.city.id\":\"madrid\"";

        Check(Cap() == "none", "examen: sin pagar");
        Send("job_started", Start); Send("job_delivered", Done("0.0"));
        Check(Cap() == "none", "examen: una entrega sin pagar no cuenta");
        int Money(Dictionary<string, object> me) => Convert.ToInt32(((Dictionary<string, object>)me["state"])["money"]);
        var unpaid = api.Me();
        var paid = api.PayExam();
        Check((string)paid["cap"] == "exam" && Money(paid) == Money(unpaid) - Convert.ToInt32(unpaid["cap_fee"]), "examen: tasa pagada desde el programa");
        Check(Money(api.PayExam()) == Money(paid), "examen: repetir el pago no cobra dos veces");
        Send("job_started", Start); Send("fine", Crash); Send("job_started", Start); Send("job_delivered", Done("0.0"));
        Check(Cap() == "none", "examen: suspende con un accidente, aunque se reabra el juego");
        Pay();
        Send("job_started", Start); Send("job_delivered", Done("0.10"));
        Check(Cap() == "none", "examen: suspende con la carga dañada");
        Pay();
        Send("fine", Crash); Send("job_started", Start); Send("fine", "\"fine.offence\":\"speeding\""); Send("job_delivered", Done("0.09"));
        Check(Cap() == "owned" && (string)api.Me()["current_city"] == "madrid", "examen: aprobado, y el jugador queda en el destino");
        Check(Money(api.PayExam()) == Money(api.Me()) && Cap() == "owned", "examen: con el CAP no se cobra");
    }

    private static void EndToEnd(string tmp, WebApi api)
    {
        if (api.Latest() is ClientRelease published) Check(api.Download(published.File).Length > 0, "completo: descarga la versión publicada");
        var state = (Dictionary<string, object>)api.Me()["state"];
        string e2e = Path.Combine(tmp, "e2e");
        Directory.CreateDirectory(e2e);
        var profile = GameProfiles.Ensure(e2e, tmp, "1", "Prueba", out _);
        var dlcs = api.SendDlcs(new[] { "dlc_balkan_e.scs", "dlc_balkan_w.scs", "dlc_iberia.scs", "dlc_polar.scs", "dlc_krone.scs", "dlc_flags_es.scs" });
        Check(Convert.ToInt32(dlcs["maps"]) == 4 && Convert.ToInt32(dlcs["other"]) == 1, "completo: DLC reconocidos por la web");
        StartSave.Write(profile, state);
        string first = SaveSync.Run(api, profile, GameProfiles.LatestSave(profile)!);
        Check(File.ReadAllText(Path.Combine(first, "game.sii")).Contains("hq_city: " + state["hq_city"]) && Directory.GetDirectories(Path.Combine(profile.Folder, "save")).Length == 1, "completo: la web acepta la partida inicial");
        string game = File.ReadAllText(Environment.GetEnvironmentVariable("ETS2E_TEST_SAVE"));
        MakeSave(profile.Folder, "autosave", game, DateTime.UtcNow);
        string dir = SaveSync.Run(api, profile, GameProfiles.LatestSave(profile)!);
        string result = File.ReadAllText(Path.Combine(dir, "game.sii")), info = File.ReadAllText(Path.Combine(dir, "info.sii"));
        Check(result.Contains("money_account: " + state["money"]) && !game.Contains("money_account: " + state["money"]), "completo: el dinero de la web llega a la partida");
        Check(info.Contains("name: \"ETS2 Economy\"") && info.Contains("info_money_account: " + state["money"]), "completo: ficha de la partida");

        // lo que escribió el plugin de verdad (prueba con plugin/test/host.cpp)
        string tel = Path.Combine(tmp, "e2e-tel");
        Directory.CreateDirectory(tel);
        File.Copy(Environment.GetEnvironmentVariable("ETS2E_TEST_TELEMETRY"), Path.Combine(tel, "200-2.jsonl"));
        string? body = null;
        new TelemetryReader(tel, "ETS2 Economy").Pump(b => { body = b; api.SendEvents(b); });
        api.SendEvents(body!); // reintento: el servidor no debe duplicarlo
        Check(!File.Exists(Path.Combine(tel, "rechazados.log")) && body != null, "completo: la web acepta la telemetría del plugin");
        Exams(api);
        int status = 0;
        try { new WebApi(Environment.GetEnvironmentVariable("ETS2E_TEST_URL"), new string('0', 64)).Me(); } catch (ApiException e) { status = e.Status; }
        Check(status == 401, "completo: token desconocido");
    }
}
