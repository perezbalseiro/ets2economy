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

    private static void Profiles(string root)
    {
        string p = Path.Combine(root, "profiles", Hex("Camión Ñ"));
        Directory.CreateDirectory(p);
        Directory.CreateDirectory(Path.Combine(root, "steam_profiles", Hex("Nube")));
        Directory.CreateDirectory(Path.Combine(root, "profiles", "copia.bak"));
        Directory.CreateDirectory(Path.Combine(root, "steam_profiles(1.62).bak", Hex("Vieja")));
        var list = GameProfiles.List(root);
        Check(list.Count == 2 && list[0].Name == "Camión Ñ" && !list[0].Cloud && list[1].Cloud, "perfiles: locales primero, sin copias .bak");
        Check(GameProfiles.NormalizeRoot(Path.Combine(root, "profiles") + Path.DirectorySeparatorChar) == root, "perfiles: acepta la carpeta profiles");
        var profile = list[0];
        Check(GameProfiles.LatestSave(profile) == null, "partida: perfil sin partidas");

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
        bool threw = false;
        try { GameProfiles.WriteWebSave(list[1], auto, game, info); } catch (InvalidOperationException) { threw = true; }
        Check(threw, "partida web: no escribe en perfiles de la nube");
    }

    private static void Telemetry(string dir)
    {
        Directory.CreateDirectory(dir);
        string file = Path.Combine(dir, "100-1.jsonl");
        const string S = "{\"type\":\"sample\",\"game_time\":5,\"data\":{\"speed_kmh\":1}}\n", E = "{\"type\":\"tollgate\",\"game_time\":5,\"data\":{\"pay.amount\":3}}\n";
        var r = new TelemetryReader(dir);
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
        r.Pump(null);
        Check(!File.Exists(file) && sent.Count == 2, "telemetría: desactivada no envía");

        File.WriteAllText(file, string.Concat(Enumerable.Repeat(E, 450)));
        r.Pump(sent.Add);
        Check(sent.Count == 5, "telemetría: lotes de 200");
    }

    private static void Install(string game)
    {
        Directory.CreateDirectory(Path.Combine(game, "bin", "win_x64"));
        Check(!GameInstall.IsGame(game), "juego: carpeta sin ejecutable");
        File.WriteAllText(Path.Combine(game, "bin", "win_x64", "eurotrucks2.exe"), "");
        Check(GameInstall.IsGame(game) && GameInstall.PluginState(game) == null, "juego: detectado, sin plugin");
        GameInstall.InstallPlugin(game);
        Check(GameInstall.PluginState(game) == true, "plugin: instalado");
        GameInstall.RemovePlugin(game);
        Check(GameInstall.PluginState(game) == null, "plugin: quitado");
        var libs = GameInstall.ParseLibraries("\"libraryfolders\"\n{\n \"0\"\n {\n  \"path\"\t\t\"E:\\\\Steam\"\n }\n}").ToList();
        Check(libs.Count == 1 && libs[0] == @"E:\Steam", "steam: lee libraryfolders.vdf");
    }

    private static void EndToEnd(string tmp, WebApi api)
    {
        var state = (Dictionary<string, object>)api.Me()["state"];
        string p = Path.Combine(tmp, "e2e", "profiles", Hex("ETS2 Economy"));
        string game = File.ReadAllText(Environment.GetEnvironmentVariable("ETS2E_TEST_SAVE"));
        MakeSave(p, "autosave", game, DateTime.UtcNow);
        var profile = GameProfiles.List(Path.Combine(tmp, "e2e"))[0];
        string dir = SaveSync.Run(api, profile, GameProfiles.LatestSave(profile)!);
        string result = File.ReadAllText(Path.Combine(dir, "game.sii")), info = File.ReadAllText(Path.Combine(dir, "info.sii"));
        Check(result.Contains("money_account: " + state["money"]) && !game.Contains("money_account: " + state["money"]), "completo: el dinero de la web llega a la partida");
        Check(info.Contains("name: \"ETS2 Economy\"") && info.Contains("info_money_account: " + state["money"]), "completo: ficha de la partida");

        // lo que escribió el plugin de verdad (prueba con plugin/test/host.cpp)
        string tel = Path.Combine(tmp, "e2e-tel");
        Directory.CreateDirectory(tel);
        File.Copy(Environment.GetEnvironmentVariable("ETS2E_TEST_TELEMETRY"), Path.Combine(tel, "200-2.jsonl"));
        string? body = null;
        new TelemetryReader(tel).Pump(b => { body = b; api.SendEvents(b); });
        api.SendEvents(body!); // reintento: el servidor no debe duplicarlo
        Check(!File.Exists(Path.Combine(tel, "rechazados.log")) && body != null, "completo: la web acepta la telemetría del plugin");
        int status = 0;
        try { new WebApi(Environment.GetEnvironmentVariable("ETS2E_TEST_URL"), new string('0', 64)).Me(); } catch (ApiException e) { status = e.Status; }
        Check(status == 401, "completo: token desconocido");
    }
}
