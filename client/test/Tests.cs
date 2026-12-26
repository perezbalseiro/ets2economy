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

    [STAThread]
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
            Tacho(Path.Combine(tmp, "tacho"));
            Device();
            Live();
            Steps();
            Sync(Path.Combine(tmp, "sync"));
            Log(Path.Combine(tmp, "log"));
            Render(Environment.GetEnvironmentVariable("ETS2E_TEST_RENDER") ?? Path.Combine(tmp, "render"));
            if (Environment.OSVersion.Platform == PlatformID.Win32NT) Windows(Environment.GetEnvironmentVariable("ETS2E_TEST_RENDER"), tmp);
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

    // profile.sii inventados con el cifrado del juego (ScsC)
    private const string ProfileWithout = "U2NzQwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAECAwQFBgcICQoLDA0ODyIAAAAHINeC/ukDh1WZdon7MgedPFh4dl/pZxwwWXF32ZOcmI31JYt/K980RWphpzHARCs=";
    private const string ProfileWith = "U2NzQwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAECAwQFBgcICQoLDA0ODz4AAAAHINeC/ukDh1WZdon7MgedPFh4dl/pZxwwWXF32ZOcmM38kBjc5cgirS2tP3SnH4mevdCOOM1TKFOwOEnliExw";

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
        Check(GameProfiles.LatestSave(profile) == null, "partida: perfil sin partidas");

        // Mod: el juego reescribe profile.sii cifrado; estos dos imitan los suyos, sin el mod y con él
        string scs = Path.Combine(home, "Euro Truck Simulator 2", "mod", "ets2economy.scs"), profileSii = Path.Combine(profile.Folder, "profile.sii");
        Check(sii.Contains(" active_mods: 1\n active_mods[0]: \"ets2economy|ETS2 Economy\"\n"), "mod: activado en los perfiles nuevos");
        GameMod.Install(home, profile, "Z", new byte[] { 1, 2 });
        Check(File.ReadAllBytes(scs).Length == 2 && File.ReadAllText(profileSii) == sii, "mod: se copia y no toca un perfil que ya lo tiene");
        byte[] without = Convert.FromBase64String(ProfileWithout), with = Convert.FromBase64String(ProfileWith);
        Check(!GameMod.IsActive(without) && GameMod.IsActive(with), "mod: lo reconoce en un perfil cifrado");
        File.WriteAllBytes(profileSii, with);
        GameMod.Install(home, profile, "Z", new byte[] { 3 });
        Check(File.ReadAllBytes(scs).Single() == 3 && File.ReadAllBytes(profileSii).SequenceEqual(with), "mod: se actualiza sin tocar el perfil");
        File.WriteAllBytes(profileSii, without);
        GameMod.Install(home, profile, "Z", new byte[] { 3 });
        Check(GameMod.IsActive(File.ReadAllBytes(profileSii)) && File.ReadAllText(profileSii).Contains(" profile_name: \"ETS2 Economy\"\n")
            && File.ReadAllBytes(Path.Combine(profile.Folder, "profile.ets2economy.sii")).SequenceEqual(without), "mod: se activa en un perfil anterior y guarda copia");
        bool refused = false;
        try { GameProfiles.Rewrite(new GameProfile(mine, "Camión Ñ"), "Z"); } catch (InvalidOperationException) { refused = true; }
        Check(refused, "mod: se niega a tocar un perfil que no es nuestro");
        // Ayudas de conducción: se apagan solo en el perfil de la web y se ve si el jugador las vuelve a activar
        string cfg = Path.Combine(profile.Folder, "config.cfg"), keys = Path.Combine(profile.Folder, "controls.sii");
        Check(DrivingAids.Active(home, profile).Count == 0, "ayudas: perfil nuevo, sin ficheros todavía");
        const string Rest = "uset g_lang \"es_es\"\nuset g_hud_notifications_keep_hidden \"0\"\n", Keep = " config_lines[1]: \"mix cam1 `keyboard.key1?0 | semantical.cam1?0`\"\r\n config_lines[2]: \"mix quickload `keyboard.f11?0 | semantical.quickload?0`\"\r\n";
        string aidsOn = Rest + "uset g_mirrors \"3\"\nuset g_adviser_keep_hidden \"0\"\nuset g_adviser_widget_minimap \"1\"\n";
        string keysOn = Keep + " config_lines[3]: \"mix cam2 `keyboard.key2?0 | semantical.cam2?0`\"\r\n config_lines[4]: \"mix showhud `keyboard.f3?0`\"\r\n config_lines[5]: \"mix advpagep `semantical.advpagep?0`\"\r\n";
        File.WriteAllText(cfg, aidsOn);
        File.WriteAllText(keys, keysOn);
        Check(DrivingAids.Active(home, profile).Count == 3, "ayudas: las reconoce");
        DrivingAids.Remove(home, profile);
        Check(File.ReadAllText(cfg) == Rest + "uset g_mirrors \"0\"\nuset g_adviser_keep_hidden \"1\"\nuset g_adviser_widget_minimap \"0\"\n", "ayudas: apagadas en la configuración sin tocar lo demás");
        Check(File.ReadAllText(keys) == Keep + " config_lines[3]: \"mix cam2 `semantical.cam2?0`\"\r\n config_lines[4]: \"mix showhud ``\"\r\n config_lines[5]: \"mix advpagep `semantical.advpagep?0`\"\r\n", "ayudas: sin tecla, y la carga rápida sigue");
        Check(DrivingAids.Active(home, profile).Count == 0, "ayudas: no queda ninguna");
        File.WriteAllText(cfg, File.ReadAllText(cfg).Replace("g_mirrors \"0\"", "g_mirrors \"1\""));
        Check(DrivingAids.Active(home, profile).Count == 1, "ayudas: ve la que se reactiva jugando");
        File.WriteAllText(Path.Combine(mine, "controls.sii"), keysOn);
        DrivingAids.Remove(home, new GameProfile(mine, "Camión Ñ"));
        Check(File.ReadAllText(Path.Combine(mine, "controls.sii")) == keysOn, "ayudas: no toca un perfil normal");
        File.Delete(Path.Combine(mine, "controls.sii"));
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

    private const int H = 60;

    /// <summary>Tacógrafo con una lista de actividades seguidas a partir de un instante.</summary>
    private static Tachograph Shift(int start, params (Activity a, int min)[] parts)
    {
        var t = new Tachograph();
        Append(t, start, parts);
        return t;
    }

    private static int Append(Tachograph t, int at, params (Activity a, int min)[] parts)
    {
        foreach (var (a, min) in parts) { t.Add(at, at + min, a); at += min; }
        return at;
    }

    private static void Tacho(string dir)
    {
        const Activity D = Activity.Drive, R = Activity.Rest, W = Activity.Work;
        const int Mon = 8 * H; // lunes a las 08:00

        // Artículo 7: 4 h 30 y pausa de 45, o de 15 y 30 en ese orden
        var s = Shift(Mon, (D, 270)).Status();
        Check(s.Continuous == 270 && s.DriveLeft == 0 && s.Stop == StopKind.Break && s.Faults.Count == 0, "4 h 30 justas no son infracción");
        s = Shift(Mon, (D, 271)).Status();
        Check(s.Faults.Count == 1 && s.Faults[0].At == Mon + 270, "un minuto más de 4 h 30 es infracción");
        Check(Shift(Mon, (D, 200), (R, 45), (D, 100)).Status().Continuous == 100, "45 minutos de pausa ponen a cero");
        Check(Shift(Mon, (D, 200), (R, 44), (D, 70)).Status().Continuous == 270, "44 minutos no bastan");
        Check(Shift(Mon, (D, 100), (R, 15), (D, 100), (R, 30), (D, 10)).Status().Continuous == 10, "pausa partida 15 + 30");
        s = Shift(Mon, (D, 100), (R, 30), (D, 100), (R, 15), (D, 10)).Status();
        Check(s.Continuous == 210 && s.BreakNeed == 30, "30 + 15 no vale: siguen faltando 30");
        Check(Shift(Mon, (D, 100), (R, 14), (D, 100), (R, 30), (D, 10)).Status().Continuous == 210, "14 minutos no son la primera parte");
        Check(Shift(Mon, (D, 100), (W, 60), (D, 10)).Status().Continuous == 110, "otros trabajos no son pausa");
        Check(Shift(Mon, (D, 100), (R, 20)).Status().BreakNeed == 45, "durante una pausa de 45 no pasa a pedir 30");
        Check(Shift(Mon, (D, 100), (R, 15), (D, 50), (R, 5)).Status().BreakNeed == 30, "durante la segunda parte faltan 30");

        // Artículo 6.1: 9 h al día, 10 h dos veces por semana
        (Activity, int)[] nine = { (D, 270), (R, 45), (D, 270) };
        s = Shift(Mon, nine).Status();
        Check(s.Day == 540 && s.Stop == StopKind.DailyRest && s.DriveLeft == 0 && s.DayLimit == 540 && s.ExtensionsLeft == 2, "9 h: toca descanso diario");
        var t = new Tachograph();
        int at = Mon;
        (Activity, int)[] ten = { (D, 270), (R, 45), (D, 270), (R, 45), (D, 60), (R, 11 * H) };
        at = Append(t, at, ten);
        at = Append(t, at, ten);
        s = t.Status();
        Check(s.ExtensionsLeft == 0 && s.Faults.Count == 0 && s.Day == 0, "dos días de 10 h están permitidos");
        Append(t, at, ten);
        Check(t.Status().Faults.Count == 1, "el tercero no");
        Check(Shift(Mon, (D, 270), (R, 45), (D, 270), (R, 45), (D, 61)).Status().Faults.Count == 1, "más de 10 h es infracción");

        // Artículo 8: descanso diario dentro de las 24 h, de 11 h o tres veces de 9
        s = Shift(Mon, (D, 60)).Status();
        Check(s.DailyRestBy == Mon + 15 * H && s.DailyRestNeed == 9 * H && s.WeeklyRestBy == Mon + 6 * 24 * H, "límites de los descansos diario y semanal");
        (Activity, int)[] shift = { (W, 5 * H), (R, 45), (W, 5 * H), (R, 45), (W, 210) }; // 15 h de jornada
        Check(Shift(Mon, shift).Status().Faults.Count == 0 && Shift(Mon, shift.Append((W, 1)).ToArray()).Status().Faults.Count == 1, "descanso diario fuera de plazo");
        t = new Tachograph();
        at = Mon;
        for (int i = 0; i < 3; i++) at = Append(t, at, (D, 60), (W, 60), (R, 9 * H));
        at = Append(t, at, (D, 60));
        s = t.Status();
        Check(s.ReducedLeft == 0 && s.DailyRestNeed == 11 * H && s.Faults.Count == 0, "tres descansos de 9 h agotan los reducidos");
        at = Append(t, at, (R, 3 * H), (D, 60));
        Check(t.Status().DailyRestNeed == 9 * H, "con 3 h ya hechas bastan 9 (descanso partido)");
        at = Append(t, at, (R, 9 * H), (D, 60));
        Check(t.Status().Faults.Count == 0 && t.Status().ReducedLeft == 0, "3 + 9 no gasta un reducido");
        at = Append(t, at, (R, 9 * H), (D, 60));
        Check(t.Status().Faults.Count == 1, "el cuarto reducido es infracción");
        at = Append(t, at, (R, 45 * H), (D, 60));
        Check(t.Status().ReducedLeft == 3, "el descanso semanal los renueva");
        Append(t, at, (R, 24 * H), (D, 60), (R, 24 * H), (D, 60));
        Check(t.Status().Faults.Count == 2, "dos descansos semanales reducidos seguidos");

        // Artículo 6.2 y 6.3: la semana empieza el lunes a las 00:00
        t = new Tachograph();
        for (int day = 0; day < 12; day++) if (day % 7 < 6) Append(t, day * 24 * H + 6 * H, (D, 270), (R, 45), (D, 270), (R, 24 * H - 585));
        s = t.Status();
        Check(s.Week == 5 * 540 && s.Fortnight == 11 * 540, "horas por semana natural");
        Check(s.Faults.Any(f => f.Text == T.L("Más de 90 h de conducción en dos semanas", "More than 90 h driving in two weeks")), "más de 90 h en dos semanas");
        Check(Shift(7 * 24 * H - 60, (D, 120)).Status().Week == 60, "una conducción que cruza el lunes se reparte");

        // Artículo 8.6 ter y 8.7: lo que le falta a un descanso semanal reducido se recupera de una vez, junto a otro de 9 h o más
        const int Week = 7 * 24 * H;
        s = Shift(Mon, (D, 60), (R, 40 * H), (D, 60)).Status();
        Check(s.Owed == 5 * H && s.OweBy == 4 * Week, "40 h de descanso semanal dejan 5 por compensar");
        s = Shift(Mon, (D, 60), (R, 40 * H), (D, 60), (R, 13 * H), (D, 60)).Status();
        Check(s.Owed == 5 * H, "9 + 4 no compensa 5: no va por partes");
        s = Shift(Mon, (D, 60), (R, 40 * H), (D, 60), (R, 14 * H), (D, 60)).Status();
        Check(s.Owed == 0 && s.ReducedLeft == 2, "9 + 5 compensa, y ese día el descanso es el reducido de 9");
        Check(Shift(Mon, (D, 60), (R, 40 * H), (D, 60), (R, 16 * H), (D, 60)).Status().ReducedLeft == 3, "11 + 5 compensa sin gastar un reducido");
        Check(Shift(Mon, (D, 60), (R, 40 * H), (D, 60), (R, 49 * H), (D, 60)).Status().Owed == 5 * H, "45 + 4 no llega");
        Check(Shift(Mon, (D, 60), (R, 40 * H), (D, 60), (R, 50 * H), (D, 60)).Status().Owed == 0, "45 + 5 sí");
        t = Shift(Mon, (D, 60), (R, 40 * H), (D, 60));
        for (int d = 3; d <= 23; d += 5) t.Add(d * 24 * H, (d * 24 + 45) * H, R);
        t.Add(4 * Week + H, 4 * Week + 2 * H, D);
        Check(t.Status().Owed == 0 && t.Status().Faults.Any(f => f.At == 4 * Week), "sin compensar en tres semanas es infracción");

        // Directiva 2002/15/CE: conducir y otros trabajos cuentan igual
        s = Shift(Mon, (W, 300), (D, 60)).Status();
        Check(s.DriveLeft == 0 && s.Stop == StopKind.Break && s.DayWork == 360 && s.Faults.Count == 0, "seis horas de trabajo piden pausa aunque se conduzca poco");
        Check(Shift(Mon, (W, 300), (D, 61)).Status().Faults.Count == 1, "más de seis horas seguidas es infracción");
        Check(Shift(Mon, (W, 200), (R, 15), (W, 200), (R, 9 * H), (W, 1)).Status().Faults.Count == 1, "15 min de pausa en más de 6 h de trabajo no bastan");
        Check(Shift(Mon, (W, 200), (R, 15), (W, 100), (R, 15), (W, 100), (R, 9 * H), (W, 1)).Status().Faults.Count == 0, "dos de 15 sí");
        Check(Shift(Mon, (W, 300), (R, 30), (W, 300), (R, 9 * H), (W, 1)).Status().Faults.Count == 1, "en más de 9 h hacen falta 45");
        (Activity, int)[] night = { (W, 300), (R, 45), (W, 300) };
        Check(Shift(5 * H, night).Status().Night == false && Shift(2 * H, night).Status().Night, "trabajo entre las 00:00 y las 04:00");
        Check(Shift(2 * H, night).Status().DriveLeft == 0 && Shift(2 * H, night.Append((W, 1)).ToArray()).Status().Faults.Count == 1 && Shift(5 * H, night.Append((W, 1)).ToArray()).Status().Faults.Count == 0, "de noche, 10 h de trabajo");
        t = new Tachograph();
        for (int d = 0; d < 5; d++) Append(t, d * 24 * H + 6 * H, (W, 300), (R, 45), (W, 360), (R, 15), (W, 60), (R, 11 * H));
        s = t.Status();
        Check(s.WeekWork == 60 * H && s.Faults.Count == 0, "60 h de trabajo en la semana");
        t.Add(5 * 24 * H + 6 * H, 5 * 24 * H + 6 * H + 1, W);
        Check(t.Status().Faults.Count == 1, "un minuto más es infracción");
        t.Add(2 * Week + H, 2 * Week + 2 * H, W);
        Check(t.Status().AverageWork == (60 * H + 1) / 2 || t.Status().AverageWork == 0, "media de las semanas completas");

        // Lectura del juego: el reloj avanza a la escala del mapa
        t = new Tachograph();
        var now = new DateTime(2026, 1, 1);
        var f0 = new LiveFrame { GameTime = Mon, Speed = 80, Engine = true, Scale = 19, TruckId = "a", Odometer = 100 };
        void Play(double minutes, Action<LiveFrame> set)
        {
            set(f0);
            double from = f0.GameTime;
            for (double m = 0; m <= minutes; m += 0.25 * f0.Scale / 60)
            {
                now = now.AddSeconds(0.25);
                f0.GameTime = (int)(from + m);
                f0.Odometer += f0.Speed * 0.25 * f0.Scale / 3600;
                t.Record(f0, now);
            }
        }
        Play(120.5, f => { });
        s = t.Status();
        Check(s.Activity == Activity.Drive && s.Continuous == 120, "dos horas del juego conduciendo: " + s.Continuous);
        Play(10.5, f => { f.Speed = 0; });
        Check(t.Status().Activity == Activity.Work, "parado sin freno de mano es otro trabajo");
        Play(46.5, f => { f.Parking = true; });
        s = t.Status();
        Check(s.Activity == Activity.Rest && s.Continuous == 0, "con el freno de mano, pausa");
        int before = t.Status().Now;
        f0.Paused = true; f0.GameTime = 1; t.Record(f0, now = now.AddSeconds(1));
        Check(t.Status().Now == before, "en los menús no se apunta nada");
        f0.Paused = false; f0.GameTime = before + 9 * H; t.Record(f0, now = now.AddSeconds(0.25));
        Check(t.Status().ActivityMin >= 9 * H && t.Status().Day == 0, "al dormir en el juego, el salto es descanso");
        f0.GameTime += 180; f0.Odometer += 70; t.Record(f0, now = now.AddHours(1));
        s = t.Status();
        Check(s.Activity == Activity.Drive && s.Continuous == 60, "con el programa cerrado se cuentan los kilómetros: " + s.Continuous);
        f0.GameTime += 60; f0.TruckId = "b"; f0.Odometer = 90000; t.Record(f0, now = now.AddHours(1));
        Check(t.Status().Activity == Activity.Rest, "otro camión no son kilómetros conducidos");
        f0.GameTime = Mon + 60;
        for (int i = 0; i < 3; i++) t.Record(f0, now = now.AddSeconds(0.25));
        s = t.Status();
        Check(s.Now == Mon + 60 && s.Continuous == 60, "cargar una partida anterior deshace lo posterior");

        string file = Path.Combine(dir, "t.json");
        t.Save(file);
        t.Save(file);
        s = Tachograph.Load(file).Status();
        Check(s.Continuous == 60 && s.Now == Mon + 60 && s.Activity == Activity.Drive, "se guarda y se recupera");
        File.WriteAllText(file, "{roto");
        Check(Tachograph.Load(file).Spans.Count == 0, "un fichero dañado empieza de cero");
    }

    /// <summary>Todo lo que puede salir en la pantalla cabe en 16 caracteres y tiene dibujo.</summary>
    private static void Device()
    {
        const Activity D = Activity.Drive, R = Activity.Rest, W = Activity.Work;
        var f = LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson));
        f.Speed = 100; f.Odometer = 1234567.8; f.NavKm = 4321;
        (string, string) Main(TachoStatus s) => TachoDevice.Lines(0, false, f, s, true, false);
        var cases = new List<TachoStatus> { new Tachograph().Status(), Shift(8 * H, (D, 285)).Status(), Shift(8 * H, (D, 260)).Status(), Shift(8 * H, (D, 100), (W, 5)).Status(),
            Shift(8 * H, (D, 100), (R, 20)).Status(), Shift(8 * H, (D, 100), (R, 50)).Status(), Shift(8 * H, (D, 270), (R, 45), (D, 270)).Status(), Shift(8 * H, (D, 270), (R, 45), (D, 270), (R, 100)).Status(),
            Shift(8 * H, (D, 60), (R, 30 * H), (D, 60)).Status(), Shift(8 * H, (D, 60), (R, 30 * H), (W, 50 * 24 * H)).Status(),
            Shift(8 * H, (D, 60), (W, 6 * 24 * H)).Status(), Shift(8 * H, (D, 60), (W, 6 * 24 * H), (R, 600)).Status() };
        for (int day = 0; day < 7; day++) cases.Add(Shift(day * 24 * H, (D, 60)).Status());
        foreach (var s in cases)
            foreach (var frame in new[] { f, null })
                for (int screen = 0; screen < TachoDevice.Screens; screen++)
                    foreach (bool on in new[] { true, false })
                    {
                        var (a, b) = TachoDevice.Lines(screen, on, frame, s, on, !on);
                        var (c, d) = TachoDevice.Lines(screen, on, frame, s, true, false);
                        foreach (string line in new[] { a, b, c, d }) Check(TachoDevice.CanShow(line), "no cabe en la pantalla: " + line);
                    }
        foreach (string city in new[] { "Łódź", "København", "Clermont-Ferrand", "Frankfurt am Main", "Plzeň", "Αθήνα", "" })
            foreach (bool on in new[] { true, false })
            {
                var (a, b) = TachoDevice.DoneLines(new LiveDelivery { To = city, Km = 4321, Damage = 1 }, on);
                Check(TachoDevice.CanShow(a) && TachoDevice.CanShow(b), "entrega en " + city + ": " + a + "/" + b);
            }
        Check(TachoDevice.DoneLines(new LiveDelivery { To = "Łódź", Km = 357.2 }, false).top == "Lódz", "ciudad sin letras raras");
        Check(Main(cases[3]) == ("\u0001\u000402h50  100km/h", "\u0002\u000400h45   \u000300h05"), "parado sin freno de mano se ve que no es pausa");
        Check(Main(cases[4]) == ("\u0002 00h20 / 00h45", "\u0002\u000400h25   ~1 min"), "durante la pausa, lo que falta");
        Check(Main(cases[7]).Item1 == "\u0002 01h40 / 09h00", "durante el descanso diario");
        Check(TachoDevice.KeyAt(new System.Drawing.PointF(130, 110)) == TachoDevice.Key.Up && TachoDevice.KeyAt(new System.Drawing.PointF(130, 50)) == TachoDevice.Key.None, "teclas");
    }

    /// <summary>La instrucción de cada momento del juego.</summary>
    private static void Steps()
    {
        const Activity D = Activity.Drive, R = Activity.Rest;
        var guide = new Guide();
        var info = new GuideInfo { Profile = "ETS2 Economy" };
        var fresh = Shift(8 * H, (D, 60)).Status();
        var f = LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson));
        string Key(LiveFrame? frame, TachoStatus? s = null, bool tacho = true, LiveDelivery? done = null, bool cancelled = false, bool other = false) =>
            (guide.Now(frame, other, done, cancelled, s ?? fresh, tacho, info)?.Key ?? "").Split('|')[0];
        Check(Key(null) == "", "sin juego no hay instrucciones");
        info.Launching = true;
        Check(Key(null) == "open" && Key(new LiveFrame()) == "open", "al abrir ETS2");
        info.Launching = false;
        Check(Key(f) == "job" && guide.Now(f, false, null, false, fresh, true, info)!.Title.Contains("Clermont-Ferrand"), "trabajo en marcha");
        f.NavKm = 0.6;
        Check(Key(f) == "arrive", "llegando");
        f.NavKm = 0;
        Check(Key(f) == "job", "sin ruta en el GPS no es llegar");
        Check(Key(f, done: new LiveDelivery()) == "done" && Key(f, cancelled: true) == "cancelled" && Key(f, other: true) == "other", "fin del trabajo y otro perfil");
        f.Job = null;
        Check(Key(f) == "", "sin trabajo aceptado no manda nada hasta saber si sobra");
        info.EmptyTo = "Zaragoza";
        Check(Key(f) == "empty", "viaje sin carga");
        info.EmptyTo = "";
        foreach (var (rule, key) in new[] { (Rule.Nothing, "nothing"), (Rule.Arrived, "arrived"), (Rule.WrongJob, "wrong"), (Rule.TakeJob, "astray"), (Rule.Delivered, "done") })
        {
            info.Rule = rule;
            Check(Key(f) == key, "fuera de la web: " + rule);
        }
        info.Rule = Rule.Fine;
        info.First = true;
        Check(Key(f) == "first", "entrega obligatoria de ETS2");
        info.Job = "Manzanas, Valencia - Madrid";
        Check(Key(f) == "take", "trabajo aceptado en la web");
        string Take() => guide.Now(f, false, null, false, fresh, true, info)!.Text;
        Check(Take().Contains(T.L("Trabajo rápido", "Quick Job")), "con el camión de la empresa");
        info.OwnTruck = true;
        Check(Take().Contains(T.L("Mercado de transportes", "Freight Market")) && !Take().Contains(T.L("Trabajo rápido", "Quick Job")), "con el camión propio");
        info.OwnTruck = false;
        info.Sync = SyncState.Working;
        Check(Key(f, done: new LiveDelivery()) == "sync", "mientras se pone al día");
        info.Sync = SyncState.LoadByHand;
        Check(Key(f) == "load", "si ETS2 no la carga solo");
        info.Sync = SyncState.Waiting;
        Check(Key(f) == "take", "en espera no se dice nada");
        var tired = Shift(8 * H, (D, 230)).Status();
        Check(Key(f, tired) == "soonBreak" && Key(f, tired, tacho: false) == "take" && Key(f, Shift(8 * H, (D, 280)).Status()) == "stopBreak", "aviso de pausa, solo con tacógrafo");
        Check(Key(f, Shift(8 * H, (D, 230), (R, 20)).Status()) == "take" && Key(f, Shift(8 * H, (D, 230), (R, 45)).Status()) == "rested", "fin de la pausa");
        Check(Key(f) == "take" && Key(f, Shift(8 * H, (D, 60), (R, 60)).Status()) == "take", "al volver a conducir se quita");
    }

    /// <summary>Lo que el tacógrafo deja para el historial de viajes de la web.</summary>
    private static void Log(string dir)
    {
        const Activity D = Activity.Drive, R = Activity.Rest;
        string Sent()
        {
            string all = "";
            new TelemetryReader(dir, "ETS2 Economy").Pump(b => all += b);
            return all;
        }
        var log = new TachoLog(dir, "ETS2 Economy");
        var f = LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson));
        var t = Shift(8 * H, (D, 100));
        f.GameTime = 8 * H + 100;
        log.Update(f, t, t.Status());
        Check(Sent() == "", "sin nada que contar no envía nada");
        int at = Append(t, f.GameTime, (D, 200), (R, 45), (Activity.Work, 5));
        log.Update(f, t, t.Status());
        string s = Sent();
        Check(s.Contains("\"type\":\"tacho_infringement\",\"game_time\":" + (8 * H + 270)) && s.Contains("\"code\":\"continuous_driving\"") && s.Contains("\"uid\":\"") && s.Contains("Más de 4 h 30") , "envía la infracción: " + s);
        log.Update(f, t, t.Status());
        Check(Sent() == "", "una sola vez");
        f.GameTime = at; f.Ended++; f.Job = null;
        log.Update(f, t, t.Status());
        s = Sent();
        Check(s.Contains("\"type\":\"tacho_summary\",\"game_time\":" + at) && s.Contains("{\"drive_min\":200,\"work_min\":5,\"rest_min\":45,\"infringements\":1}"), "resumen solo de ese trabajo: " + s);
        log.Update(f, t, t.Status());
        Check(Sent() == "" && Directory.GetFiles(dir).Length == 0, "sin repetirlo ni dejar ficheros");
        f.Session = "3-4"; f.Ended = 5;
        log.Update(f, t, t.Status());
        Check(Sent() == "", "abrir el juego de nuevo no es terminar un trabajo");

        // Un fichero de una versión anterior ya tenía infracciones: no se envían como nuevas
        string old = Path.Combine(dir, "viejo.json");
        Shift(8 * H, (D, 300)).Save(old);
        File.WriteAllText(old, File.ReadAllText(old).Replace("\"Sent\":[]", "\"Sent\":null"));
        t = Tachograph.Load(old);
        log.Update(f, t, t.Status());
        Check(t.Status().Faults.Count == 1 && Sent() == "", "las infracciones antiguas no se envían");
    }

    private const string LiveJson = "{\"session\":\"1-2\",\"profile\":\"ETS2 Economy\",\"game_time\":4835,\"paused\":false,\"scale\":19.000,\"speed_kmh\":86.400,\"limit_kmh\":80.000,\"cruise_kmh\":85.000,"
        + "\"rpm\":1180.000,\"rpm_limit\":2500.000,\"gear\":12,\"parking\":false,\"engine\":true,\"odometer_km\":48210.500,\"fuel_l\":412.000,\"fuel_capacity_l\":900.000,\"fuel_range_km\":1240.000,\"fuel_warning\":false,"
        + "\"nav_km\":318.400,\"nav_min\":262.000,\"rest_stop_min\":300,\"truck_damage\":0.018,\"cargo_damage\":0.000,\"truck\":\"Volvo FH\",\"truck_id\":\"vehicle.volvo.fh_2024\","
        + "\"job\":{\"cargo\":\"Manzanas de A Coruña\",\"cargo.mass\":18400.000,\"source.city\":\"Valencia\",\"source.company\":\"Tradeaux\",\"destination.city\":\"Clermont-Ferrand\",\"destination.company\":\"Eurogoodies\","
        + "\"income\":21450,\"delivery.time\":5420,\"planned_distance.km\":982}}";

    private static void Live()
    {
        var f = LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson));
        Check(f.GameTime == 4835 && f.Speed == 86.4 && f.Engine && !f.Parking && f.Job != null && f.Job.To == "Clermont-Ferrand" && f.Job.Due == 5420, "datos del juego");
        Check(LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson.Substring(0, LiveJson.IndexOf("\"job\"")) + "\"job\":null}")).Job == null, "sin trabajo");
        if (Environment.OSVersion.Platform != PlatformID.Win32NT) return; // la memoria compartida con nombre es de Windows
        var reader = new LiveReader();
        Check(reader.Read() == null, "sin el juego no hay datos");
        using (var map = System.IO.MemoryMappedFiles.MemoryMappedFile.CreateNew(LiveReader.MapName, 8192))
        using (var view = map.CreateViewAccessor())
        {
            var json = Encoding.UTF8.GetBytes(LiveJson);
            view.Write(4, json.Length);
            view.WriteArray(8, json, 0, json.Length);
            view.Write(0, 1);
            Check(reader.Read() == null, "a medio escribir no se lee");
            view.Write(0, 2);
            Check(reader.Read()?.Truck == "Volvo FH", "memoria compartida del plugin");
        }
        Check(reader.Read() == null, "al cerrar el juego se acaban los datos");
    }

    /// <summary>Dibuja las dos ventanas en PNG. Sirve para verlas sin el juego.</summary>
    private static void Render(string dir)
    {
        Directory.CreateDirectory(dir);
        const Activity D = Activity.Drive, R = Activity.Rest, W = Activity.Work;
        var f = LiveFrame.Parse(Encoding.UTF8.GetBytes(LiveJson));
        // Lunes a miércoles a las 08:35 + lo conducido hoy; el reloj de la muestra es jueves 08:35
        var days = new[] { (D, 270), (R, 45), (D, 250), (R, 875) };
        var t = new Tachograph();
        int at = Append(t, 6 * H, days);
        at = Append(t, at, days);
        at = Append(t, at, days);
        t.Add(at, f.GameTime, D);
        Shot(dir, "tracker", Dashboard.TrackerSize, 1, g => Dashboard.DrawTracker(g, f, t.Status(), true, false));
        Shot(dir, "overlay", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, t.Status(), true, false));
        for (int i = 1; i < TachoDevice.Screens; i++) Shot(dir, "overlay-pantalla-" + i, TachoDevice.Size, 1, g => TachoDevice.Draw(g, i, false, false, f, t.Status(), true, false));
        Shot(dir, "overlay-amarillo", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 1, true, false, f, t.Status(), true, false));
        Shot(dir, "overlay-pequeno", TachoDevice.Size, 0.8f, g => TachoDevice.Draw(g, 0, false, false, f, t.Status(), true, false));
        t.Add(f.GameTime, f.GameTime + 110, D);
        f.GameTime += 110;
        Shot(dir, "overlay-limite", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, t.Status(), true, false));
        t.Add(f.GameTime, f.GameTime + 15, D);
        t.Add(f.GameTime + 15, f.GameTime + 45, R);
        f.GameTime += 45; f.Speed = 0; f.Parking = true; f.Limit = 0;
        Shot(dir, "overlay-pausa", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, t.Status(), true, false));
        // El aviso más largo
        var late = Shift(8 * H, (D, 270), (R, 45), (D, 230));
        Shot(dir, "tracker-descanso", Dashboard.TrackerSize, 1, g => Dashboard.DrawTracker(g, f, late.Status(), true, false));
        Shot(dir, "overlay-descanso", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, late.Status(), true, false));
        Shot(dir, "overlay-terminado", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, t.Status(), true, false, new LiveDelivery { To = "Clermont-Ferrand", Km = 982, Damage = 0.02 }));
        Shot(dir, "overlay-terminado-2", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, false, f, t.Status(), true, false, new LiveDelivery { To = "Clermont-Ferrand", Km = 982, Damage = 0.02 }));
        var over = Shift(8 * H, (D, 285)).Status();
        t = Shift(6 * H, (W, 30), (D, 240), (R, 40 * H), (D, 270), (R, 45), (D, 100));
        Shot(dir, "tracker-compensar", Dashboard.TrackerSize, 1, g => Dashboard.DrawTracker(g, f, t.Status(), true, false));
        Shot(dir, "overlay-pasado", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, over, true, false));
        Shot(dir, "tracker-sin-juego", Dashboard.TrackerSize, 1, g => Dashboard.DrawTracker(g, null, new Tachograph().Status(), true, false));
        Shot(dir, "overlay-ayudas", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, f, t.Status(), true, false, null, true));
        Shot(dir, "overlay-ayudas-2", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, false, f, t.Status(), true, false, null, true));
        Shot(dir, "overlay-sin-juego", TachoDevice.Size, 2, g => TachoDevice.Draw(g, 0, false, true, null, new Tachograph().Status(), true, false));
        void Step(string name, System.Drawing.Color back, GuideStep? step, bool menu = false)
        {
            using var image = GuideForm.Render(step!, 1.5f, menu);
            Check(image.GetPixel(0, 0).A == 0 && image.GetPixel(image.Width / 2, 8).A is > 200 and < 255, "la instrucción se lee sobre cualquier fondo");
            using var on = new System.Drawing.Bitmap(image.Width + 60, image.Height + 60);
            using (var g = System.Drawing.Graphics.FromImage(on)) { g.Clear(back); g.DrawImage(image, 30, 30, image.Width, image.Height); }
            on.Save(Path.Combine(dir, name + ".png"), System.Drawing.Imaging.ImageFormat.Png);
        }
        var guide = new Guide();
        var info = new GuideInfo { Profile = "ETS2 Economy", Launching = true };
        foreach (var size in new[] { new System.Drawing.Size(1920, 1080), new System.Drawing.Size(2560, 1440), new System.Drawing.Size(3840, 2160) })
        {
            // El aviso del SDK ocupa el centro: algo más de un tercio de la altura
            using var open = GuideForm.Render(guide.Now(null, false, null, false, t.Status(), true, info)!, size.Height / 1080f, true);
            var place = GuideForm.Place(new System.Drawing.Rectangle(System.Drawing.Point.Empty, size), open.Size, true);
            Check(place.Y > 0 && place.Y + open.Height < size.Height * 0.32, "en los menús no tapa la ventana del centro: " + (place.Y + open.Height) + " de " + size.Height);
        }
        Step("instruccion-abrir", System.Drawing.Color.SteelBlue, guide.Now(null, false, null, false, t.Status(), true, info), true);
        Step("instruccion-trabajo", System.Drawing.Color.WhiteSmoke, guide.Now(f, false, null, false, new Tachograph().Status(), true, info));
        Step("instruccion-terminado", System.Drawing.Color.DarkOliveGreen, guide.Now(f, false, new LiveDelivery(), false, t.Status(), true, info));
        Step("instruccion-pausa", System.Drawing.Color.Gray, guide.Now(f, false, null, false, over, true, info));
        Check(Directory.GetFiles(dir, "*.png").Length >= 6, "se dibujan las ventanas");
    }

    [System.Runtime.InteropServices.DllImport("user32.dll")] private static extern IntPtr GetForegroundWindow();
    [System.Runtime.InteropServices.DllImport("user32.dll")] private static extern int GetWindowLong(IntPtr window, int index);

    private static void Wait(int ms)
    {
        for (var end = DateTime.UtcNow.AddMilliseconds(ms); DateTime.UtcNow < end; System.Threading.Thread.Sleep(20)) System.Windows.Forms.Application.DoEvents();
    }

    /// <summary>Las ventanas de verdad, con otra a pantalla completa que hace de ETS2.</summary>
    private static void Windows(string? shots, string tmp)
    {
        using var game = new System.Windows.Forms.Form { FormBorderStyle = System.Windows.Forms.FormBorderStyle.None, WindowState = System.Windows.Forms.FormWindowState.Maximized, BackColor = System.Drawing.Color.SteelBlue };
        using var map = System.IO.MemoryMappedFiles.MemoryMappedFile.CreateNew(LiveReader.MapName, 8192);
        using var view = map.CreateViewAccessor();
        var json = Encoding.UTF8.GetBytes(LiveJson);
        view.Write(4, json.Length);
        view.WriteArray(8, json, 0, json.Length);
        view.Write(0, 2);
        string owner = "prueba-" + Guid.NewGuid().ToString("N");
        using var tracker = new Tracker(new Settings(), save: false, Path.Combine(tmp, "telemetry"));
        tracker.UseProfile("ETS2 Economy", owner);
        game.Show();
        game.Activate();
        Wait(300);
        var front = GetForegroundWindow();
        Check(front == game.Handle, "el juego tiene el foco");
        OverlayForm? Overlay() => System.Windows.Forms.Application.OpenForms.OfType<OverlayForm>().SingleOrDefault(w => w.Visible);
        Wait(1500);
        Check(tracker.Frame?.Truck == "Volvo FH", "el tracker recibe los datos");
        Check(Overlay() != null && (GetWindowLong(Overlay()!.Handle, -20) & 8) != 0, "el tacógrafo sale solo al empezar el trabajo");
        Check(GetForegroundWindow() == front, "y no le quita el foco al juego");
        Capture(shots, "win-overlay");
        Overlay()!.Press(TachoDevice.Key.Down);
        Wait(100);
        Check(GetForegroundWindow() == front, "las teclas tampoco le quitan el foco");

        // Instrucción en el centro
        using (var guide = new GuideForm())
        {
            var step = new Guide().Now(tracker.Frame, false, null, false, new Tachograph().Status(), true, new GuideInfo())!;
            var screen = System.Windows.Forms.Screen.PrimaryScreen.Bounds;
            var now = DateTime.UtcNow;
            guide.Tell(step, null, false, now);
            Check(!guide.Visible, "con el juego tapado no sale");
            guide.Tell(step, screen, false, now);
            Wait(300);
            Check(guide.Visible && GetForegroundWindow() == front && (GetWindowLong(guide.Handle, -20) & 0x20) != 0, "la instrucción sale sin quitar el foco y deja pasar los clics");
            Capture(shots, "win-instruccion");
            guide.Tell(step, screen, false, now.AddSeconds(step.Seconds + 1));
            Check(!guide.Visible, "y se quita sola");
            guide.Tell(step, screen, false, now.AddSeconds(step.Seconds + 2));
            Check(!guide.Visible, "sin repetirse");
        }

        int seq = 2;
        void Send(string text)
        {
            var j = Encoding.UTF8.GetBytes(text);
            view.Write(0, seq + 1);
            view.Write(4, j.Length);
            view.WriteArray(8, j, 0, j.Length);
            view.Write(0, seq += 2);
        }
        string head = LiveJson.Substring(0, LiveJson.IndexOf("\"job\""));
        string menu = head.Replace("\"paused\":false", "\"paused\":true");
        // Entrega: el juego avisa y retira el trabajo
        const string Done = "\"deliveries\":1,\"ended\":1,\"delivery\":{\"distance.km\":982.000,\"cargo.damage\":0.020}}";
        Send(head + "\"job\":null," + Done);
        Wait(700);
        Check(tracker.Finished != null && tracker.Finished.To == "Clermont-Ferrand" && tracker.Finished.Km == 982 && Overlay() != null, "al entregar anuncia el trabajo terminado");
        Capture(shots, "win-terminado");
        Wait(5500);
        Check(Overlay() != null, "sigue mientras no se sale al menú");
        Send(System.Text.RegularExpressions.Regex.Replace(menu, "\"truck_id\":\"[^\"]*\"", "\"truck_id\":\"\"") + "\"job\":null," + Done);
        Wait(700);
        Check(Overlay() == null, "y se cierra al salir al menú");
        string next = LiveJson.Substring(0, LiveJson.Length - 1) + ",\"deliveries\":1,\"ended\":1,\"delivery\":null}";
        Send(next.Replace("\"paused\":false", "\"paused\":true"));
        Wait(700);
        Check(Overlay() == null, "cargando la partida todavía no");
        Send(next);
        Wait(700);
        Check(Overlay() != null && GetForegroundWindow() == front, "vuelve con el siguiente trabajo, sin quitar el foco");
        tracker.ToggleOverlay();
        Wait(700);
        Check(Overlay() == null, "Ctrl+F9 lo quita y no vuelve solo");
        tracker.SetAuto(false);
        Send(head + "\"job\":null,\"deliveries\":1,\"ended\":2,\"delivery\":null}");
        Wait(700);
        Check(tracker.Cancelled && tracker.Finished == null, "trabajo cancelado");
        Send(next.Replace("\"ended\":1", "\"ended\":2"));
        Wait(700);
        Check(Overlay() == null, "sin tacógrafo no sale");
        tracker.SetAuto(true);
        Check(Overlay() != null, "y al activarlo, sí");
        tracker.UseProfile(null, "");
        File.Delete(Tachograph.FileFor(owner));
        if (shots == null) return; // usa los ajustes del usuario: solo en el servidor de pruebas
        tracker.Dispose();
        new Settings { Url = "http://127.0.0.1:9" }.Save();
        // Con Application.Run, como en el programa. Sin él, el menú instala un gancho de mensajes que nadie quita
        // y Windows puede llamarlo al cerrar, con .NET ya parado: el proceso acaba en 0xC000041D con todo bien.
        using var main = new MainForm(true);
        System.Runtime.ExceptionServices.ExceptionDispatchInfo? error = null;
        main.Shown += (_, _) =>
        {
            try { ProgramWindow(main, shots); }
            catch (Exception e) { error = System.Runtime.ExceptionServices.ExceptionDispatchInfo.Capture(e); }
            finally { main.Close(); }
        };
        System.Windows.Forms.Application.Run(main);
        error?.Throw();
    }

    private static void ProgramWindow(MainForm main, string shots)
    {
        main.Activate();
        Wait(4000);
        Capture(shots, "win-programa");
        var bar = main.Controls.OfType<System.Windows.Forms.MenuStrip>().Single();
        var settings = (System.Windows.Forms.ToolStripMenuItem)bar.Items[0];
        settings.ShowDropDown();
        Wait(300);
        using (var b = new System.Drawing.Bitmap(settings.DropDown.Width, settings.DropDown.Height))
        {
            settings.DropDown.DrawToBitmap(b, settings.DropDown.ClientRectangle);
            Check(b.GetPixel(b.Width - 6, settings.DropDownItems[0].Bounds.Top + settings.DropDownItems[0].Height / 2).GetBrightness() < 0.3 && settings.DropDownItems.Count == 6, "menú oscuro con letra clara");
        }
        Check(main.Controls.OfType<TrackerView>().Single() is { Visible: true, Height: > 200 }, "el tracker está siempre en la ventana");
        Capture(shots, "win-menu");
        settings.HideDropDown();
    }

    private static void Capture(string? dir, string name)
    {
        if (dir == null) return;
        var b = System.Windows.Forms.Screen.PrimaryScreen.Bounds;
        using var image = new System.Drawing.Bitmap(b.Width, b.Height);
        using (var g = System.Drawing.Graphics.FromImage(image)) g.CopyFromScreen(b.Location, System.Drawing.Point.Empty, b.Size);
        image.Save(Path.Combine(dir, name + ".png"), System.Drawing.Imaging.ImageFormat.Png);
    }

    private static void Shot(string dir, string name, System.Drawing.Size size, float scale, Action<System.Drawing.Graphics> draw)
    {
        using var b = new System.Drawing.Bitmap((int)(size.Width * scale), (int)(size.Height * scale));
        using (var g = System.Drawing.Graphics.FromImage(b))
        {
            g.Clear(Dashboard.Back);
            g.ScaleTransform(scale, scale);
            draw(g);
        }
        b.Save(Path.Combine(dir, name + ".png"), System.Drawing.Imaging.ImageFormat.Png);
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

        File.WriteAllText(file, E + E.Replace("tollgate", "job_delivered") + E.Replace("tollgate", "job_cancelled"));
        r.Pump(sent.Add);
        Check(r.JobsEnded == 2, "telemetría: cuenta los trabajos terminados");
    }

    /// <summary>Puesta al día con el juego abierto: hace de juego y de web.</summary>
    private static void Sync(string home)
    {
        var profile = GameProfiles.Ensure(home, home + "-no", "7", "X", out _);
        string log = Path.Combine(home, "Euro Truck Simulator 2", "game.log.txt"), quick = Path.Combine(profile.Folder, "save", "quicksave", "game.sii");
        File.WriteAllText(log, "00:00:01.000 : Loading save. Type: 5\n");
        var now = DateTime.UtcNow;
        var pressed = new List<string>();
        var closed = new List<bool>();
        int prepared = 0;
        bool jobInSave = false;
        var sync = new GameSync(home, profile, true, b => { pressed.Add(b); return true; }, save =>
        {
            prepared++;
            return jobInSave ? null : GameProfiles.WriteWebSave(profile, save, Encoding.ASCII.GetBytes("web " + prepared), Encoding.ASCII.GetBytes("info"));
        }, force => closed.Add(force), () => now);
        var driving = new LiveFrame { Speed = 60, Job = new LiveJob() };
        var parked = new LiveFrame();
        bool Step(LiveFrame? f, bool needed, double seconds = 1) { now = now.AddSeconds(seconds); return sync.Step(f, needed); }

        MakeSave(profile.Folder, "autosave", "antes de entregar", now.AddMinutes(-1));
        Check(!Step(null, true) && sync.State == SyncState.Done && !Step(parked, false, 10) && pressed.Count == 0, "al día: sin juego o sin cambios no hace nada");
        Check(!Step(driving, true) && sync.State == SyncState.Waiting && !Step(parked, true) && sync.State == SyncState.Waiting && pressed.Count == 0, "al día: espera a que acabe el trabajo");
        Check(!Step(parked, true, 3) && pressed.SequenceEqual(new[] { "Save" }) && prepared == 0, "al día: un guardado anterior no vale y pide otro");
        Step(parked, true);
        Check(pressed.Count == 1, "al día: no repite la petición enseguida");
        jobInSave = true;
        MakeSave(profile.Folder, "autosave_job", "con trabajo", now.AddSeconds(-0.5));
        Check(!Step(parked, true, 0.5) && prepared == 0, "al día: espera a que el guardado esté completo");
        Check(!Step(parked, true, 3) && !Step(parked, true) && prepared == 1, "al día: descarta el que tiene un trabajo en curso y no lo reenvía");
        jobInSave = false;
        MakeSave(profile.Folder, "autosave", "después de entregar", now);
        Check(Step(parked, true, 3) && File.ReadAllText(quick) == "web 2" && pressed.Last() == "Load" && sync.State == SyncState.Working, "al día: prepara la partida y pide cargarla");
        File.AppendAllText(log, "00:10:00.000 : Loading save. Type: 2\n");
        Check(!Step(parked, false) && sync.State == SyncState.Done, "al día: reconoce que el juego la ha cargado");
        Check(Step(parked, true, 3) && prepared == 3 && pressed.Count(p => p == "Save") == 1, "al día: si no se ha movido, un cambio en la web usa la misma partida");
        Step(parked, false, 13);
        Check(sync.State == SyncState.LoadByHand && !Step(parked, false) && sync.State == SyncState.LoadByHand, "al día: si el juego no responde, avisa");
        File.AppendAllText(log, "00:11:00.000 : Loading save. Type: 1\n");
        Check(!Step(parked, false) && sync.State == SyncState.Done, "al día: quita el aviso cuando el jugador la carga");
        Check(!File.Exists(Path.Combine(profile.Folder, "save", "quicksave", "ets2economy.txt")) && Directory.GetDirectories(Path.Combine(profile.Folder, "save")).Length == 4, "al día: un solo hueco de la web");

        // Al acabar no se vuelve a cargar: se guarda y se cierra
        int saves = pressed.Count(p => p == "Save"), loads = pressed.Count(p => p == "Load");
        void Leave(LiveFrame? f, double seconds, bool atOnce = false) { now = now.AddSeconds(seconds); sync.Step(f, true, true, atOnce); }
        Leave(driving, 1);
        Leave(parked, 1);
        Leave(parked, 5);
        Leave(parked, 5);
        Check(closed.Count == 0 && sync.State == SyncState.Leaving && pressed.Count(p => p == "Save") == saves + 1, "cierre: sin guardar no cierra, y pide el guardado");
        Leave(parked, 40);
        Check(closed.Count == 0, "cierre: por mucho que tarde en guardar");
        MakeSave(profile.Folder, "autosave", "entregado", now);
        Leave(parked, 1);
        Check(closed.Count == 0, "cierre: espera a que el guardado esté completo");
        Leave(parked, 2);
        Check(closed.SequenceEqual(new[] { false }) && pressed.Count(p => p == "Load") == loads, "cierre: guardado, cierra sin volver a cargar");
        Leave(parked, 20);
        Check(closed.Count == 1, "cierre: da tiempo a que salga");
        Leave(parked, 11);
        Check(closed.SequenceEqual(new[] { false, true }), "cierre: si no responde, lo fuerza");
        Step(null, false);
        Leave(new LiveFrame { Speed = 80 }, 1);
        Check(closed.Count == 2, "cierre: en marcha espera");
        Leave(new LiveFrame { Speed = 80 }, 1, true);
        Check(closed.Count == 3 && !closed[2], "cierre: conduciendo por su cuenta no espera");
        Step(null, false);
        Rules();
        Check(GameProfiles.Applied(profile) == "", "al día: sin huella al principio");
        GameProfiles.SetApplied(profile, "abc");
        Check(GameProfiles.Applied(profile) == "abc", "al día: recuerda la huella");
    }

    /// <summary>A ETS2 solo se entra para conducir lo elegido en la web.</summary>
    private static void Rules()
    {
        var now = DateTime.UtcNow;
        var rule = new DriveRule();
        LiveFrame Frame(string cargo = "", double speed = 60, int deliveries = 0, string session = "s") => new LiveFrame
        {
            Session = session, GameTime = 100, Speed = speed, Deliveries = deliveries, Job = cargo == "" ? null : new LiveJob { CargoId = cargo, FromId = "valencia", ToId = "madrid" },
        };
        Rule Step(LiveFrame? f, Permit p, int seconds = 1)
        {
            for (int i = 0; i < seconds; i++) { now = now.AddSeconds(1); rule.Step(f, p, now); }
            return rule.Now;
        }
        var web = Permit.Read(WebApi.Json(Encoding.UTF8.GetBytes("{\"intro\":false,\"job\":{\"cargo_id\":\"apples\",\"from_id\":\"valencia\",\"to_id\":\"madrid\"}}")));
        var intro = Permit.Read(WebApi.Json(Encoding.UTF8.GetBytes("{\"intro\":true,\"job\":null}")));
        var none = Permit.Read(WebApi.Json(Encoding.UTF8.GetBytes("{\"intro\":false,\"job\":null,\"empty_trip\":null}")));
        var empty = Permit.Read(WebApi.Json(Encoding.UTF8.GetBytes("{\"job\":null,\"empty_trip\":{\"to\":\"Zaragoza\",\"to_en\":\"Zaragoza\"}}")));
        Check(web.Any && intro.Any && empty.Any && !none.Any && empty.EmptyTo == "Zaragoza", "permiso: lo que dice la web");
        Check(Step(new LiveFrame(), none) == Rule.Fine && !rule.Leave, "regla: en el menú principal no cierra");
        Check(Step(Frame("apples"), web, 600) == Rule.Fine && Step(Frame(), empty, 600) == Rule.Fine && Step(Frame("coal"), intro, 600) == Rule.Fine && !rule.Leave, "regla: trabajo de la web, viaje sin carga e introducción");
        Check(Step(Frame(speed: 0), web, 600) == Rule.Fine && !rule.Leave, "regla: parado puede coger su trabajo con calma");
        Check(Step(Frame(), web, 100) == Rule.TakeJob && !rule.Leave && Step(Frame(speed: 0), web, 60) == Rule.TakeJob && !rule.Leave, "regla: avisa si conduce sin cogerlo, y parado no cuenta");
        Check(Step(Frame("apples"), web) == Rule.Fine && Step(Frame(), web, 100) == Rule.TakeJob && !rule.Leave, "regla: al cogerlo empieza de cero");
        Step(Frame(), web, 30);
        Check(rule.Leave && rule.Astray, "regla: a los 2 minutos cierra");
        Check(Step(null, web) == Rule.Fine && !rule.Leave, "regla: cerrado el juego, se olvida");
        Check(Step(Frame("coal"), web, 100) == Rule.WrongJob && !rule.Leave && Step(Frame("coal"), web, 30) == Rule.WrongJob && rule.Astray, "regla: otro trabajo avisa y después cierra");
        Step(null, web);
        Check(Step(Frame(deliveries: 3), web) == Rule.TakeJob, "regla: entregas de antes de mirar no cuentan");
        Step(Frame("apples", deliveries: 3), web);
        Check(Step(Frame("apples", deliveries: 4), web) == Rule.Delivered && rule.Leave && !rule.Astray && Step(Frame(speed: 0, deliveries: 4), none, 60) == Rule.Delivered, "regla: tras entregar, cierra");
        Step(null, none);
        Step(Frame(), empty, 60);
        Check(Step(Frame(), none) == Rule.Arrived && rule.Leave && !rule.Astray, "regla: al llegar sin carga, cierra al parar");
        Check(Step(Frame(session: "otra", speed: 0), none) == Rule.Nothing && rule.Leave && !rule.Astray, "regla: sin nada que conducir, cierra");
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
        string steam = game + "-steam", library = game + "-disco";
        string there = Path.Combine(library, "steamapps", "common", "Euro Truck Simulator 2");
        Directory.CreateDirectory(Path.Combine(steam, "steamapps"));
        Directory.CreateDirectory(Path.Combine(there, "bin", "win_x64"));
        File.WriteAllText(Path.Combine(steam, "steamapps", "libraryfolders.vdf"), $"\"path\" \"{library.Replace(@"\", @"\\")}\"");
        Check(GameInstall.Find(new[] { null, steam }, new string?[] { null, "" }) == null, "juego: biblioteca sin el juego");
        Check(GameInstall.Find(new[] { steam }, new[] { game }) == game, "juego: encontrado donde lo apunta Windows");
        File.WriteAllText(Path.Combine(there, "bin", "win_x64", "eurotrucks2.exe"), "");
        Check(GameInstall.Find(new[] { null, steam }, new[] { game }) == there, "juego: encontrado en otra biblioteca de Steam");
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

    /// <summary>
    /// Un trabajo de la bolsa, de la web al juego y vuelta. ETS2E_TEST_JOB es una orden que acepta uno y escribe su carga y sus ciudades.
    /// Sin ETS2E_TEST_REAL (un game.sii de verdad, con empresas) no se mira la partida.
    /// </summary>
    private static void Board(WebApi api, string tmp)
    {
        string? accept = Environment.GetEnvironmentVariable("ETS2E_TEST_JOB"), real = Environment.GetEnvironmentVariable("ETS2E_TEST_REAL");
        if (string.IsNullOrEmpty(accept) || string.IsNullOrEmpty(real)) return;
        api.Me();
        string before = api.Sync;
        string[] job;
        using (var p = System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo("php", accept) { UseShellExecute = false, RedirectStandardOutput = true })!) job = p.StandardOutput.ReadToEnd().Trim().Split('|');
        int Money(Dictionary<string, object> me) => Convert.ToInt32(((Dictionary<string, object>)me["state"])["money"]);
        var me = api.Me();
        Check(api.Sync != before && me["job"] is Dictionary<string, object> j && j["started"] is false, "bolsa: aceptar un trabajo pide poner el juego al día");
        string home = Path.Combine(tmp, "bolsa");
        var profile = GameProfiles.Ensure(home, tmp, "1", "Prueba", out _);
        string slot = MakeSave(profile.Folder, "autosave", "", DateTime.UtcNow);
        File.Copy(real, Path.Combine(slot, "game.sii"), true);
        string saved = File.ReadAllText(Path.Combine(SaveSync.Run(api, profile, slot, true)!, "game.sii"));
        Check(saved.Contains(" cargo: cargo." + job[0] + "\n") && saved.Split(new[] { " cargo: cargo." }, StringSplitOptions.None).Length == 2, "bolsa: en la partida solo queda el trabajo de la web");
        Check(GameProfiles.Applied(profile) == api.Sync && GameProfiles.Played(profile), "bolsa: huella apuntada");
        int n = 0;
        void Send(string type, string cargo, string data) => api.SendEvents("{\"events\":[{\"uid\":\"bolsa-" + Guid.NewGuid().ToString("N") + ":" + n++ + "\",\"type\":\"" + type + "\",\"game_time\":900,\"data\":{\"cargo.id\":\"" + cargo
            + "\",\"source.city.id\":\"" + job[1] + "\",\"destination.city.id\":\"" + job[2] + "\"" + data + "}}]}");
        Send("job_started", job[0], "");
        Check(((Dictionary<string, object>)api.Me()["job"])["started"] is true && api.Sync == GameProfiles.Applied(profile), "bolsa: cogido en el juego");
        Send("job_cancelled", job[0], "");
        Check(((Dictionary<string, object>)api.Me()["job"])["started"] is false, "bolsa: cancelado en el juego, se puede volver a coger");
        Send("job_delivered", "otra", ",\"cargo.damage\":0.0,\"delivery.time\":100,\"revenue\":9999");
        Check(Money(api.Me()) == Money(me), "bolsa: otra entrega no cobra");
        Send("job_delivered", job[0], ",\"cargo.damage\":0.5,\"delivery.time\":100,\"revenue\":9999");
        var after = api.Me();
        Check(after["job"] == null && Math.Abs(Money(after) - Money(me) - Convert.ToInt32(job[3]) / 2) <= 1 && api.Sync != GameProfiles.Applied(profile), "bolsa: al entregar cobra lo de la web menos los daños");
        Check(File.ReadAllText(Path.Combine(SaveSync.Run(api, profile, slot, true)!, "game.sii")).Contains(" money_account: " + Money(after) + "\n"), "bolsa: el juego queda con el dinero de la web");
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
        Board(api, tmp);
        int status = 0;
        try { new WebApi(Environment.GetEnvironmentVariable("ETS2E_TEST_URL"), new string('0', 64)).Me(); } catch (ApiException e) { status = e.Status; }
        Check(status == 401, "completo: token desconocido");
    }
}
