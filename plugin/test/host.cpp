// Hace de juego: carga el plugin, registra sus funciones y simula un porte corto. Uso: host.exe <plugin.dll> -homedir <carpeta nueva> [cierre]
// Con "cierre" (y cierre.dll) comprueba lo que pasa si el programa se cierra con el juego abierto.
#include <windows.h>
#include <cstdio>
#include <cstring>
#include <initializer_list>
#include <map>
#include <string>
#include "scssdk_input.h"
#include "scssdk_telemetry.h"
#include "eurotrucks2/scssdk_eut2.h"
#include "eurotrucks2/scssdk_telemetry_eut2.h"

static std::map<scs_event_t, scs_telemetry_event_callback_t> events;
static std::map<std::string, std::pair<scs_telemetry_channel_callback_t, scs_context_t>> channels;

SCSAPI_VOID logMsg(const scs_log_type_t, const scs_string_t m) { printf("log: %s\n", m); }
SCSAPI_RESULT regEvent(const scs_event_t e, const scs_telemetry_event_callback_t c, const scs_context_t) { events[e] = c; return SCS_RESULT_ok; }
SCSAPI_RESULT unregEvent(const scs_event_t) { return SCS_RESULT_ok; }
SCSAPI_RESULT regChannel(const scs_string_t n, const scs_u32_t, const scs_value_type_t, const scs_u32_t, const scs_telemetry_channel_callback_t c, const scs_context_t x) { channels[n] = {c, x}; return SCS_RESULT_ok; }
SCSAPI_RESULT unregChannel(const scs_string_t, const scs_u32_t, const scs_value_type_t) { return SCS_RESULT_ok; }

static scs_input_device_t device;
SCSAPI_RESULT regDevice(const scs_input_device_t *const d) { device = *d; return d->input_count == 2 && strcmp(d->inputs[0].name, "quicksave") == 0 && strcmp(d->inputs[1].name, "quickload") == 0 ? SCS_RESULT_ok : SCS_RESULT_generic_error; }
/** Un fotograma de los mandos: los eventos que da el plugin, como "1+" (pulsa carga) o "0-" (suelta guardado). */
static std::string inputFrame()
{
    std::string r;
    scs_input_event_t e{};
    while (device.input_event_callback(&e, SCS_INPUT_EVENT_CALLBACK_FLAG_first_in_frame, nullptr) == SCS_RESULT_ok && r.size() < 20) r += std::to_string(e.input_index) + (e.value_bool.value ? "+" : "-");
    return r;
}
static bool ask(const wchar_t *name) { HANDLE h = OpenEventW(EVENT_MODIFY_STATE, FALSE, name); const bool ok = h && SetEvent(h); if (h) CloseHandle(h); return ok; }

static scs_named_value_t str(const char *n, const char *v) { scs_named_value_t r{}; r.name = n; r.index = SCS_U32_NIL; r.value.type = SCS_VALUE_TYPE_string; r.value.value_string.value = v; return r; }
static scs_named_value_t num(const char *n, long long v) { scs_named_value_t r{}; r.name = n; r.index = SCS_U32_NIL; r.value.type = SCS_VALUE_TYPE_s64; r.value.value_s64.value = v; return r; }
static scs_named_value_t flt(const char *n, float v) { scs_named_value_t r{}; r.name = n; r.index = SCS_U32_NIL; r.value.type = SCS_VALUE_TYPE_float; r.value.value_float.value = v; return r; }
static void channel(const char *n, scs_value_t v) { auto &c = channels.at(n); c.first(n, SCS_U32_NIL, &v, c.second); }
static void config(const char *id, const scs_named_value_t *a) { scs_telemetry_configuration_t c{id, a}; events[SCS_TELEMETRY_EVENT_configuration](SCS_TELEMETRY_EVENT_configuration, &c, nullptr); }
static void gameplay(const char *id, const scs_named_value_t *a) { scs_telemetry_gameplay_event_t e{id, a}; events[SCS_TELEMETRY_EVENT_gameplay](SCS_TELEMETRY_EVENT_gameplay, &e, nullptr); }
static void frame() { events[SCS_TELEMETRY_EVENT_frame_end](SCS_TELEMETRY_EVENT_frame_end, nullptr, nullptr); }

// Registro del juego de mentira, en la carpeta que el cliente pasaría en -homedir
static std::wstring logFile;
static bool fakeLog(const char *home)
{
    const std::wstring base(home, home + strlen(home)), dir = base + L"\\Euro Truck Simulator 2";
    if (!CreateDirectoryW(base.c_str(), nullptr) || !CreateDirectoryW(dir.c_str(), nullptr)) return false;
    fclose(_wfopen((base + L"\\ets2economy.txt").c_str(), L"wb"));
    logFile = dir + L"\\game.log.txt";
    return true;
}
static void writeLog(const char *s) { FILE *f = _wfopen(logFile.c_str(), L"ab"); if (f) { fputs(s, f); fclose(f); } }

/** Contador de la memoria compartida: sube 2 con cada escritura. -1 si no está. */
static LONG liveSeq()
{
    HANDLE m = OpenFileMappingW(FILE_MAP_READ, FALSE, L"Local\\ETS2EconomyLive");
    const LONG *p = m ? static_cast<const LONG *>(MapViewOfFile(m, FILE_MAP_READ, 0, 0, 0)) : nullptr;
    const LONG seq = p ? *p : -1;
    if (p) UnmapViewOfFile(p);
    if (m) CloseHandle(m);
    return seq;
}

/** Lo que lee el tracker del cliente. */
static bool liveOk(LONG seq, std::initializer_list<const char *> expected)
{
    HANDLE m = OpenFileMappingW(FILE_MAP_READ, FALSE, L"Local\\ETS2EconomyLive");
    const char *p = m ? static_cast<const char *>(MapViewOfFile(m, FILE_MAP_READ, 0, 0, 0)) : nullptr;
    if (!p) return false;
    const LONG *head = reinterpret_cast<const LONG *>(p);
    const std::string json(p + 8, static_cast<size_t>(head[1]));
    printf("tracker: %s\n", json.c_str());
    const bool ok = head[0] == seq;
    UnmapViewOfFile(p);
    CloseHandle(m);
    for (const char *s : expected)
        if (json.find(s) == std::string::npos) return false;
    return ok;
}

static int closes = 0;
static LRESULT CALLBACK gameProc(HWND w, UINT m, WPARAM a, LPARAM b) { if (m == WM_CLOSE) { ++closes; return 0; } return DefWindowProcW(w, m, a, b); }
static bool notice() { HWND w = FindWindowW(L"ETS2EconomyNotice", nullptr); return w && IsWindowVisible(w); }
/** El juego sigue funcionando un rato. Devuelve los mandos que ha pulsado el plugin. */
static std::string play(int seconds)
{
    std::string pressed;
    for (int i = 0; i < seconds * 10; ++i) {
        MSG m;
        while (PeekMessageW(&m, nullptr, 0, 0, PM_REMOVE)) DispatchMessageW(&m);
        frame();
        pressed += inputFrame();
        Sleep(100);
    }
    return pressed;
}

/** El plugin avisa, guarda y cierra cuando falta el programa, y solo con el perfil de la web. */
static int closing()
{
    WNDCLASSW c = {};
    c.lpfnWndProc = gameProc;
    c.hInstance = GetModuleHandleW(nullptr);
    c.lpszClassName = L"juego";
    RegisterClassW(&c);
    CreateWindowExW(0, L"juego", L"juego", WS_POPUP | WS_VISIBLE, 0, 0, 800, 600, nullptr, nullptr, c.hInstance, nullptr);
    HANDLE client = CreateMutexW(nullptr, TRUE, L"ETS2EconomyClient");
    scs_value_t v{}; v.type = SCS_VALUE_TYPE_u32; v.value_u32.value = 5000; channel("game.time", v);
    CloseHandle(client);
    if (!play(8).empty() || notice() || closes) { printf("cierre: con otro perfil no debe hacer nada\n"); return 1; }
    client = CreateMutexW(nullptr, TRUE, L"ETS2EconomyClient");
    writeLog("00:09:00.000 : New profile selected: 'ETS2 Economy'\n");
    if (!play(9).empty() || notice() || closes) { printf("cierre: con el programa abierto no debe hacer nada\n"); return 1; }
    CloseHandle(client);
    play(4);
    if (!notice() || closes) { printf("cierre: falta el aviso\n"); return 1; }
    client = CreateMutexW(nullptr, TRUE, L"ETS2EconomyClient");
    if (!play(6).empty() || notice() || closes) { printf("cierre: al volver a abrir el programa debe seguir\n"); return 1; }
    CloseHandle(client);
    const std::string pressed = play(9);
    if (pressed != "0+0-" || closes || !notice()) { printf("cierre: primero guarda (%s, %d)\n", pressed.c_str(), closes); return 1; }
    play(10);
    if (closes != 1) { printf("cierre: no cierra el juego (%d)\n", closes); return 1; }
    return 0;
}

int main(int argc, char **argv)
{
    HMODULE dll = argc > 1 ? LoadLibraryA(argv[1]) : nullptr;
    if (!dll) { printf("no carga la DLL\n"); return 1; }
    auto init = reinterpret_cast<scs_result_t (__stdcall *)(scs_u32_t, const scs_telemetry_init_params_t *)>(reinterpret_cast<void *>(GetProcAddress(dll, "scs_telemetry_init")));
    auto shutdown = reinterpret_cast<void (__stdcall *)()>(reinterpret_cast<void *>(GetProcAddress(dll, "scs_telemetry_shutdown")));
    if (!init || !shutdown) { printf("faltan funciones exportadas\n"); return 1; }

    if (argc < 4 || !fakeLog(argv[3])) { printf("falta -homedir con una carpeta que no exista\n"); return 1; }
    writeLog("00:00:10.424 : Set profile finished: 'Mi perfil'\n00:00:10.459 : New profile selected: 'Mi perfil'\n");

    scs_telemetry_init_params_v101_t p{};
    p.common.game_name = "Euro Truck Simulator 2";
    p.common.game_id = "ats";
    p.common.log = logMsg;
    p.register_for_event = regEvent; p.unregister_from_event = unregEvent;
    p.register_for_channel = regChannel; p.unregister_from_channel = unregChannel;
    if (init(SCS_TELEMETRY_VERSION_1_01, &p) != SCS_RESULT_unsupported) { printf("debe rechazar otros juegos\n"); return 1; }
    p.common.game_id = SCS_GAME_ID_EUT2;
    if (init(SCS_TELEMETRY_VERSION_1_01, &p) != SCS_RESULT_ok) { printf("init falla\n"); return 1; }

    auto inputInit = reinterpret_cast<scs_result_t (__stdcall *)(scs_u32_t, const scs_input_init_params_t *)>(reinterpret_cast<void *>(GetProcAddress(dll, "scs_input_init")));
    auto inputShutdown = reinterpret_cast<void (__stdcall *)()>(reinterpret_cast<void *>(GetProcAddress(dll, "scs_input_shutdown")));
    scs_input_init_params_v100_t in{};
    in.common = p.common;
    in.register_device = regDevice;
    if (!inputInit || !inputShutdown || inputInit(SCS_INPUT_VERSION_1_00, &in) != SCS_RESULT_ok) { printf("no registra los mandos\n"); return 1; }

    if (argc > 4) {
        const int bad = closing();
        inputShutdown();
        shutdown();
        FreeLibrary(dll);
        if (!bad) printf("ok\n");
        return bad;
    }

    const scs_named_value_t end{};
    scs_named_value_t truck[] = {str("brand", "Volvo"), str("name", "FH \"Globetrotter\""), str("id", "vehicle.volvo.fh_2024"), str("license.plate", "1234 BCD"), end};
    config("truck", truck);
    scs_named_value_t trailer[] = {str("id", "scs.box"), str("license.plate", "R 5678 FGH"), end}, hitch[] = {str("license.plate", "otra"), end};
    config("trailer.0", trailer);
    config("trailer.1", hitch);
    scs_value_t v{}; v.type = SCS_VALUE_TYPE_u32; v.value_u32.value = 5000; channel("game.time", v);
    v = {}; v.type = SCS_VALUE_TYPE_float; v.value_float.value = 22.5f; channel("truck.speed", v);
    v = {}; v.type = SCS_VALUE_TYPE_float; v.value_float.value = 1234.5f; channel("truck.odometer", v);
    v = {}; v.type = SCS_VALUE_TYPE_dplacement; v.value_dplacement.position = {-45000.25, 10, 31000.5}; channel("truck.world.placement", v);
    v = {}; v.type = SCS_VALUE_TYPE_float; v.value_float.value = 0.0125f; channel("truck.wear.cabin", v); channel("trailer.0.wear.body", v);
    v = {}; v.type = SCS_VALUE_TYPE_bool; v.value_bool.value = 1; channel("trailer.0.connected", v);
    events[SCS_TELEMETRY_EVENT_started](SCS_TELEMETRY_EVENT_started, nullptr, nullptr);
    scs_named_value_t job[] = {str("cargo.id", "apples"), str("cargo", "Manzanas de A Coru\xc3\xb1" "a"), str("source.city.id", "valencia"), str("destination.city.id", "madrid"), num("income", 1200), flt("cargo.mass", 18000), end};
    config("job", job);
    config("job", job); // el juego la repite: no debe duplicarse
    v = {}; v.type = SCS_VALUE_TYPE_float; v.value_float.value = 357000; channel("truck.navigation.distance", v);
    v = {}; v.type = SCS_VALUE_TYPE_bool; v.value_bool.value = 1; channel("truck.engine.enabled", v);
    const ULONGLONG start = GetTickCount64();
    frame(); frame();
    // Dos fotogramas seguidos son una sola escritura, salvo que la máquina tarde más de los 100 ms que espera el plugin
    const LONG first = GetTickCount64() - start < 100 ? 2 : liveSeq();
    if ((first != 2 && first != 4) || !liveOk(first, {"\"game_time\":5000", "\"paused\":false", "\"speed_kmh\":81.000", "\"nav_km\":357.000", "\"engine\":true", "\"destination.city.id\":\"madrid\"", "\"deliveries\":0"})) { printf("la memoria compartida no tiene lo esperado\n"); return 1; }
    // Con un trabajo en marcha guarda, pero no carga
    if (!inputFrame().empty() || !ask(L"Local\\ETS2EconomySave") || !ask(L"Local\\ETS2EconomyLoad")) { printf("mandos: sin peticiones no debe pulsar\n"); return 1; }
    frame();
    if (inputFrame() != "0+" || inputFrame() != "0-" || !inputFrame().empty()) { printf("mandos: guardado rapido\n"); return 1; }
    writeLog("00:09:00.000 : New profile selected: 'ETS2 Economy'\n");
    scs_named_value_t toll[] = {num("pay.amount", 12), end};
    gameplay("player.tollgate.paid", toll);
    scs_named_value_t none[] = {end};
    config("job", none);
    scs_named_value_t done[] = {num("revenue", 1150), flt("cargo.damage", 0.02f), flt("distance.km", 357), end};
    gameplay("job.delivered", done);
    Sleep(150);
    const LONG before = liveSeq();
    frame();
    if (!liveOk(before + 2, {"\"deliveries\":1", "\"ended\":1", "\"distance.km\":357.000", "\"job\":null"})) { printf("la entrega no llega al tracker\n"); return 1; }
    ask(L"Local\\ETS2EconomyLoad");
    frame();
    if (inputFrame() != "1+" || inputFrame() != "1-" || !inputFrame().empty()) { printf("mandos: carga rapida\n"); return 1; }
    ask(L"Local\\ETS2EconomyLoad");
    frame();
    Sleep(2200);
    if (!inputFrame().empty()) { printf("mandos: la peticion debe caducar\n"); return 1; }
    inputShutdown();
    if (GetFileAttributesA(argv[1]) != INVALID_FILE_ATTRIBUTES) { printf("la DLL sigue en plugins\n"); return 1; }
    shutdown();
    FreeLibrary(dll);
    printf("ok\n");
    return 0;
}
