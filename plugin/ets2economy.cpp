// Plugin de telemetría de ETS2 Economy.
//
// El juego lo carga desde bin\win_x64\plugins. Solo lee datos del SDK oficial de SCS y los apunta como líneas JSON en
// %LOCALAPPDATA%\ETS2Economy\telemetry\<fecha>-<pid>.jsonl. No usa la red: el cliente de escritorio las envía a la web.
// Al ir a fichero no se pierde ninguna entrega aunque el cliente esté cerrado o no haya conexión.
// También registra un dispositivo de entrada con dos botones, guardado rápido y carga rápida, que pulsa cuando lo pide el cliente:
// así el juego vuelve a cargar la partida con el dinero y el trabajo de la web sin cerrarse.
// Si el cliente se cierra con la partida de la web abierta, avisa sobre el juego, guarda y lo cierra (ver "Sin el programa").
// Para el tracker y el tacógrafo, además, deja el estado actual en memoria compartida diez veces por segundo.
#ifndef WINVER
#define WINVER 0x0601
#define _WIN32_WINNT 0x0601
#endif
#include <windows.h>
#include <shellapi.h>
#include <share.h>
#include <cstdio>
#include <cmath>
#include <ctime>
#include <string>

#include "scssdk_input.h"
#include "scssdk_telemetry.h"
#include "eurotrucks2/scssdk_eut2.h"
#include "eurotrucks2/scssdk_telemetry_eut2.h"

namespace {

const ULONGLONG SAMPLE_MS = 5000, LIVE_MS = 100;

const int TRAILERS = 3; // un tren de carretera lleva como mucho tres

struct State {
    scs_u32_t gameTime = 0;
    float speed = 0, odometer = 0, fuel = 0, cargoDamage = 0;
    double x = 0, z = 0;
    bool paused = true;
    std::string truck, truckId, plate, trailerPlate, jobKey, cargo, from, to;
    // Solo para el tracker
    float scale = 0, limit = 0, cruise = 0, rpm = 0, range = 0, navDistance = 0, navTime = 0, fuelCapacity = 0, rpmLimit = 0;
    float wear[5] = {}, trailerWear[TRAILERS][3] = {};
    bool trailer[TRAILERS] = {};
    scs_s32_t gear = 0, restStop = 0;
    bool parking = false, engine = false, fuelWarning = false;
    std::string job, delivery;
    unsigned deliveries = 0, ended = 0;
};

State st;
FILE *out = nullptr;
ULONGLONG lastSample = 0, lastLive = 0;
HANDLE liveMap = nullptr;
struct Live { volatile LONG seq; LONG size; char json[8184]; } *live = nullptr;
std::string session;
scs_log_t gameLog = nullptr;

void log(const char *msg)
{
    if (gameLog) gameLog(SCS_LOG_TYPE_message, msg);
}

// --- Guardado y carga rápidos

/** Botón del dispositivo. El nombre es el del control del juego: el SDK los une sin que el jugador configure nada. */
struct Button {
    const char *name, *label;
    const wchar_t *event;
    HANDLE request;
    ULONGLONG asked; // cuándo lo pidió el cliente; 0 si no hay nada pendiente
    bool down;
};
Button buttons[] = {
    {"quicksave", "Quick save", L"Local\\ETS2EconomySave", nullptr, 0, false},
    {"quickload", "Quick load", L"Local\\ETS2EconomyLoad", nullptr, 0, false},
};
const ULONGLONG REQUEST_MS = 2000;
bool inputReady = false;

/**
 * Recoge lo que pida el cliente. Si el juego no atiende a los mandos en ese momento, la petición caduca: una carga rápida que
 * saltara minutos después haría perder lo conducido. Con un trabajo en marcha no se carga nunca.
 */
void readRequests()
{
    if (!inputReady) return;
    for (Button &b : buttons) {
        if (b.request && WaitForSingleObject(b.request, 0) == WAIT_OBJECT_0) {
            const bool allowed = &b == &buttons[0] || st.jobKey.empty();
            b.asked = allowed ? GetTickCount64() : 0;
            log((std::string("[ETS2 Economy] pedido ") + b.name + (allowed ? "" : ", rechazado: hay un trabajo en marcha")).c_str());
        }
    }
}

/** El juego la llama en cada fotograma hasta que no quedan eventos. Cada botón se pulsa en uno y se suelta en el siguiente. */
SCSAPI_RESULT onInput(scs_input_event_t *const event, const scs_u32_t flags, const scs_context_t)
{
    static bool sent = false; // ya se ha dado el cambio de este fotograma
    if (sent) { sent = false; return SCS_RESULT_not_found; }
    if (flags & SCS_INPUT_EVENT_CALLBACK_FLAG_first_after_activation) for (Button &b : buttons) b.down = false;
    for (scs_u32_t i = 0; i < 2; ++i) {
        Button &b = buttons[i];
        if (!b.down) {
            if (!b.asked) continue;
            const bool late = GetTickCount64() - b.asked > REQUEST_MS;
            b.asked = 0;
            if (late) continue;
            log((std::string("[ETS2 Economy] pulsado ") + b.name).c_str());
        }
        b.down = !b.down;
        event->input_index = i;
        event->value_bool.value = b.down ? 1 : 0;
        sent = true;
        return SCS_RESULT_ok;
    }
    return SCS_RESULT_not_found;
}

std::string quote(const char *s)
{
    std::string r = "\"";
    for (; s && *s; ++s) {
        const unsigned char c = static_cast<unsigned char>(*s);
        if (c == '"' || c == '\\') { r += '\\'; r += *s; }
        else if (c < 0x20) { char b[8]; snprintf(b, sizeof b, "\\u%04x", c); r += b; }
        else r += *s;
    }
    return r + "\"";
}

std::string number(double v, int decimals = 3)
{
    if (!std::isfinite(v)) return "0";
    char b[40];
    snprintf(b, sizeof b, "%.*f", decimals, v);
    // el separador decimal depende del idioma del proceso; JSON exige punto
    for (char *p = b; *p; ++p) if (*p == ',') *p = '.';
    return b;
}

/** Valor del SDK como JSON; vacío si el tipo no interesa (vectores, posiciones). */
std::string json(const scs_value_t &v)
{
    switch (v.type) {
        case SCS_VALUE_TYPE_bool: return v.value_bool.value ? "true" : "false";
        case SCS_VALUE_TYPE_s32: return std::to_string(v.value_s32.value);
        case SCS_VALUE_TYPE_u32: return std::to_string(v.value_u32.value);
        case SCS_VALUE_TYPE_u64: return std::to_string(v.value_u64.value);
        case SCS_VALUE_TYPE_s64: return std::to_string(v.value_s64.value);
        case SCS_VALUE_TYPE_float: return number(v.value_float.value);
        case SCS_VALUE_TYPE_double: return number(v.value_double.value);
        case SCS_VALUE_TYPE_string: return quote(v.value_string.value);
        default: return "";
    }
}

/** Todos los atributos simples de un evento o configuración: {"cargo.id":"...", ...} */
std::string object(const scs_named_value_t *a)
{
    std::string r = "{";
    for (; a && a->name; ++a) {
        const std::string v = json(a->value);
        if (v.empty()) continue;
        if (r.size() > 1) r += ',';
        r += quote(a->name) + ":" + v;
    }
    return r + "}";
}

const scs_named_value_t *find(const scs_named_value_t *a, const char *name)
{
    for (; a && a->name; ++a) if (strcmp(a->name, name) == 0) return a;
    return nullptr;
}

std::string text(const scs_named_value_t *a, const char *name)
{
    const scs_named_value_t *v = find(a, name);
    return v && v->value.type == SCS_VALUE_TYPE_string && v->value.value_string.value ? v->value.value_string.value : "";
}

float real(const scs_named_value_t *a, const char *name)
{
    const scs_named_value_t *v = find(a, name);
    return v && v->value.type == SCS_VALUE_TYPE_float ? v->value.value_float.value : 0;
}

std::wstring gameLogPath; // vacía si no se juega con la carpeta de la web
long long gameLogPos = 0;
std::string gameLogRest, profile;
volatile LONG ownProfile = 0; // se juega con el perfil de la web; lo lee también el hilo que vigila el programa

/**
 * El SDK no dice con qué perfil se juega, pero el juego lo apunta en game.log.txt: "New profile selected: 'Nombre'".
 * Solo se lee el de la carpeta de la web; con cualquier otra el perfil queda vacío y el cliente no envía nada.
 * Lee lo añadido desde la última vez. Con el perfil en cada línea, el cliente envía solo los viajes del perfil de la web.
 */
void readProfile()
{
    FILE *f = gameLogPath.empty() ? nullptr : _wfsopen(gameLogPath.c_str(), L"rb", _SH_DENYNO);
    if (!f) return;
    _fseeki64(f, 0, SEEK_END);
    if (_ftelli64(f) < gameLogPos) { gameLogPos = 0; gameLogRest.clear(); }
    _fseeki64(f, gameLogPos, SEEK_SET);
    char buf[16384];
    size_t n;
    while ((n = fread(buf, 1, sizeof buf, f)) > 0) {
        gameLogPos += static_cast<long long>(n);
        gameLogRest.append(buf, n);
        size_t end;
        while ((end = gameLogRest.find('\n')) != std::string::npos) {
            static const std::string KEY = " : New profile selected: '";
            const std::string line = gameLogRest.substr(0, end);
            gameLogRest.erase(0, end + 1);
            const size_t a = line.find(KEY), b = line.rfind('\'');
            if (a != std::string::npos && b >= a + KEY.size()) profile = line.substr(a + KEY.size(), b - a - KEY.size());
        }
    }
    fclose(f);
    // El programa los llama "ETS2 Economy", "ETS2 Economy 2"...
    InterlockedExchange(&ownProfile, profile.compare(0, 12, "ETS2 Economy") == 0);
}

void emit(const char *type, const std::string &data)
{
    if (!out) return;
    readProfile();
    fprintf(out, "{\"type\":\"%s\",\"game_time\":%u,\"profile\":%s,\"data\":%s}\n", type, st.gameTime, quote(profile.c_str()).c_str(), data.c_str());
    fflush(out);
}

/** Abre la memoria compartida. Si falla, solo se queda sin datos el tracker. */
void openLive()
{
    session = std::to_string(GetCurrentProcessId()) + "-" + std::to_string(GetTickCount64());
    lastLive = 0;
    liveMap = CreateFileMappingW(INVALID_HANDLE_VALUE, nullptr, PAGE_READWRITE, 0, sizeof(Live), L"Local\\ETS2EconomyLive");
    if (liveMap) live = static_cast<Live *>(MapViewOfFile(liveMap, FILE_MAP_WRITE, 0, 0, sizeof(Live)));
}

void closeLive()
{
    if (live) UnmapViewOfFile(live);
    if (liveMap) CloseHandle(liveMap);
    live = nullptr;
    liveMap = nullptr;
}

void writeLive()
{
    if (!live) return;
    float wear = 0;
    for (const float w : st.wear) if (w > wear) wear = w;
    std::string d = "{\"session\":" + quote(session.c_str()) + ",\"profile\":" + quote(profile.c_str())
        + ",\"game_time\":" + std::to_string(st.gameTime) + ",\"paused\":" + (st.paused ? "true" : "false")
        + ",\"scale\":" + number(st.scale) + ",\"speed_kmh\":" + number(std::fabs(st.speed) * 3.6) + ",\"limit_kmh\":" + number(st.limit * 3.6)
        + ",\"cruise_kmh\":" + number(st.cruise * 3.6) + ",\"rpm\":" + number(st.rpm) + ",\"rpm_limit\":" + number(st.rpmLimit)
        + ",\"gear\":" + std::to_string(st.gear) + ",\"parking\":" + (st.parking ? "true" : "false") + ",\"engine\":" + (st.engine ? "true" : "false")
        + ",\"odometer_km\":" + number(st.odometer) + ",\"fuel_l\":" + number(st.fuel) + ",\"fuel_capacity_l\":" + number(st.fuelCapacity)
        + ",\"fuel_range_km\":" + number(st.range) + ",\"fuel_warning\":" + (st.fuelWarning ? "true" : "false")
        + ",\"nav_km\":" + number(st.navDistance / 1000) + ",\"nav_min\":" + number(st.navTime / 60) + ",\"rest_stop_min\":" + std::to_string(st.restStop)
        + ",\"truck_damage\":" + number(wear) + ",\"cargo_damage\":" + number(st.cargoDamage)
        + ",\"truck\":" + quote(st.truck.c_str()) + ",\"truck_id\":" + quote(st.truckId.c_str())
        + ",\"job\":" + (st.job.empty() ? "null" : st.job)
        + ",\"deliveries\":" + std::to_string(st.deliveries) + ",\"ended\":" + std::to_string(st.ended) + ",\"delivery\":" + (st.delivery.empty() ? "null" : st.delivery) + "}";
    if (d.size() > sizeof live->json) return;
    // Impar mientras se escribe: el cliente descarta lo que lea a medias
    InterlockedIncrement(&live->seq);
    live->size = static_cast<LONG>(d.size());
    memcpy(live->json, d.data(), d.size());
    InterlockedIncrement(&live->seq);
}

SCSAPI_VOID onGameplay(const scs_event_t, const void *const info, const scs_context_t)
{
    const auto *e = static_cast<const scs_telemetry_gameplay_event_t *>(info);
    static const struct { const char *id, *type; } MAP[] = {
        {SCS_TELEMETRY_GAMEPLAY_EVENT_job_delivered, "job_delivered"},
        {SCS_TELEMETRY_GAMEPLAY_EVENT_job_cancelled, "job_cancelled"},
        {SCS_TELEMETRY_GAMEPLAY_EVENT_player_fined, "fine"},
        {SCS_TELEMETRY_GAMEPLAY_EVENT_player_tollgate_paid, "tollgate"},
        {SCS_TELEMETRY_GAMEPLAY_EVENT_player_use_ferry, "ferry"},
        {SCS_TELEMETRY_GAMEPLAY_EVENT_player_use_train, "train"},
    };
    for (const auto &m : MAP) {
        if (strcmp(e->id, m.id) != 0) continue;
        std::string data = object(e->attributes);
        // el evento de entrega no dice qué carga era: se añade la del trabajo en curso
        if (strncmp(m.type, "job_", 4) == 0) {
            data.pop_back();
            if (data.size() > 1) data += ',';
            data += "\"cargo.id\":" + quote(st.cargo.c_str()) + ",\"source.city.id\":" + quote(st.from.c_str())
                + ",\"destination.city.id\":" + quote(st.to.c_str()) + "}";
        }
        if (strcmp(m.type, "job_delivered") == 0) {
            st.delivery = data;
            ++st.deliveries;
        }
        if (strncmp(m.type, "job_", 4) == 0) ++st.ended; // entregado o cancelado
        emit(m.type, data);
    }
}

SCSAPI_VOID onConfiguration(const scs_event_t, const void *const info, const scs_context_t)
{
    const auto *c = static_cast<const scs_telemetry_configuration_t *>(info);
    if (strcmp(c->id, SCS_TELEMETRY_CONFIG_truck) == 0) {
        st.truckId = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_id);
        st.truck = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_brand) + " " + text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_name);
        st.plate = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_license_plate);
        st.fuelCapacity = real(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_fuel_capacity);
        st.rpmLimit = real(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_rpm_limit);
        return;
    }
    // Con varios remolques, el primero: es el que va enganchado al camión
    if (strcmp(c->id, SCS_TELEMETRY_CONFIG_trailer ".0") == 0) {
        st.trailerPlate = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_license_plate);
        return;
    }
    if (strcmp(c->id, SCS_TELEMETRY_CONFIG_job) != 0) return;
    const std::string cargo = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_cargo_id);
    if (cargo.empty()) {
        // Sin trabajo. No se borran carga ni ciudades: el evento de entrega puede llegar después de este.
        st.jobKey.clear();
        st.job.clear();
        return;
    }
    st.job = object(c->attributes);
    st.cargo = cargo;
    st.from = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_source_city_id);
    st.to = text(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_destination_city_id);
    // El juego repite esta configuración varias veces por trabajo (al enganchar, al cargar...): solo cuenta la primera.
    const scs_named_value_t *income = find(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_income);
    const scs_named_value_t *due = find(c->attributes, SCS_TELEMETRY_CONFIG_ATTRIBUTE_delivery_time);
    const std::string key = cargo + "|" + st.from + "|" + st.to + "|" + (income ? json(income->value) : "") + "|" + (due ? json(due->value) : "");
    if (key == st.jobKey) return;
    st.jobKey = key;
    emit("job_started", object(c->attributes));
}

SCSAPI_VOID onPause(const scs_event_t event, const void *const, const scs_context_t)
{
    st.paused = event == SCS_TELEMETRY_EVENT_paused;
}

/** Desgaste de cada pieza. Con varios remolques, el de la peor pieza; sin remolque enganchado no se manda. */
std::string wearJson()
{
    std::string r = ",\"truck_wear\":[";
    for (int i = 0; i < 5; ++i) r += (i ? "," : "") + number(st.wear[i], 5);
    r += "]";
    if (!st.trailer[0]) return r;
    r += ",\"trailer_wear\":[";
    for (int part = 0; part < 3; ++part) {
        float worst = 0;
        for (int t = 0; t < TRAILERS; ++t) if (st.trailer[t] && st.trailerWear[t][part] > worst) worst = st.trailerWear[t][part];
        r += (part ? "," : "") + number(worst, 5);
    }
    return r + "]";
}

SCSAPI_VOID onFrameEnd(const scs_event_t, const void *const, const scs_context_t)
{
    const ULONGLONG now = GetTickCount64();
    readRequests();
    if (now - lastLive >= LIVE_MS) {
        lastLive = now;
        writeLive();
    }
    if (st.gameTime == 0 || (lastSample && now - lastSample < SAMPLE_MS)) return;
    lastSample = now;
    std::string d = "{\"speed_kmh\":" + number(std::fabs(st.speed) * 3.6) + ",\"odometer_km\":" + number(st.odometer)
        + ",\"fuel_l\":" + number(st.fuel) + ",\"cargo_damage\":" + number(st.cargoDamage) + wearJson()
        + ",\"x\":" + number(st.x) + ",\"z\":" + number(st.z) + ",\"paused\":" + (st.paused ? "true" : "false")
        + ",\"truck\":" + quote(st.truck.c_str()) + ",\"truck_id\":" + quote(st.truckId.c_str()) + ",\"truck_plate\":" + quote(st.plate.c_str());
    if (st.trailer[0]) d += ",\"trailer_plate\":" + quote(st.trailerPlate.c_str());
    if (!st.jobKey.empty()) {
        d += ",\"cargo\":" + quote(st.cargo.c_str()) + ",\"from\":" + quote(st.from.c_str()) + ",\"to\":" + quote(st.to.c_str());
    }
    emit("sample", d + "}");
}

SCSAPI_VOID storeFloat(const scs_string_t, const scs_u32_t, const scs_value_t *const v, const scs_context_t ctx)
{
    if (v && v->type == SCS_VALUE_TYPE_float) *static_cast<float *>(ctx) = v->value_float.value;
}

SCSAPI_VOID storeInt(const scs_string_t, const scs_u32_t, const scs_value_t *const v, const scs_context_t ctx)
{
    if (v && v->type == SCS_VALUE_TYPE_s32) *static_cast<scs_s32_t *>(ctx) = v->value_s32.value;
}

SCSAPI_VOID storeBool(const scs_string_t, const scs_u32_t, const scs_value_t *const v, const scs_context_t ctx)
{
    if (v && v->type == SCS_VALUE_TYPE_bool) *static_cast<bool *>(ctx) = v->value_bool.value != 0;
}

SCSAPI_VOID storeTime(const scs_string_t, const scs_u32_t, const scs_value_t *const v, const scs_context_t)
{
    if (v && v->type == SCS_VALUE_TYPE_u32) st.gameTime = v->value_u32.value;
}

SCSAPI_VOID storePlacement(const scs_string_t, const scs_u32_t, const scs_value_t *const v, const scs_context_t)
{
    if (v && v->type == SCS_VALUE_TYPE_dplacement) {
        st.x = v->value_dplacement.position.x;
        st.z = v->value_dplacement.position.z;
    }
}

/** Carpeta que el cliente pasó al juego en -homedir, reconocible por su marca; vacía si el jugador abrió el juego por su cuenta. */
std::wstring webHome()
{
    std::wstring home;
    int n = 0;
    LPWSTR *args = CommandLineToArgvW(GetCommandLineW(), &n);
    for (int i = 1; args && i + 1 < n; ++i) if (_wcsicmp(args[i], L"-homedir") == 0) home = args[i + 1];
    if (args) LocalFree(args);
    return !home.empty() && GetFileAttributesW((home + L"\\ets2economy.txt").c_str()) != INVALID_FILE_ATTRIBUTES ? home : L"";
}

// --- Sin el programa

#ifndef ALONE_MS // la prueba lo compila con menos tiempo
#define ALONE_MS 180000
#define NOTICE_MS 10000
#endif
const ULONGLONG SAVE_MS = 10000, AGAIN_MS = 60000;
HANDLE guardThread = nullptr, guardStop = nullptr;
std::wstring noticeTitle, noticeText;

/** El cliente tiene este mutex mientras está abierto; si falla o se cierra, Windows lo quita. */
bool clientOpen()
{
    HANDLE m = OpenMutexW(SYNCHRONIZE, FALSE, L"ETS2EconomyClient");
    if (m) CloseHandle(m);
    return m != nullptr || GetLastError() == ERROR_ACCESS_DENIED;
}

LRESULT CALLBACK noticeProc(HWND w, UINT msg, WPARAM wp, LPARAM lp)
{
    if (msg != WM_PAINT) return DefWindowProcW(w, msg, wp, lp);
    PAINTSTRUCT ps;
    HDC dc = BeginPaint(w, &ps);
    RECT r;
    GetClientRect(w, &r);
    HBRUSH back = CreateSolidBrush(RGB(20, 28, 33)), edge = CreateSolidBrush(RGB(245, 184, 0));
    FillRect(dc, &r, back);
    FrameRect(dc, &r, edge);
    DeleteObject(back);
    DeleteObject(edge);
    SetBkMode(dc, TRANSPARENT);
    const int unit = r.bottom / 9;
    const auto line = [&](const std::wstring &s, int top, int size, int weight, COLORREF color) {
        HFONT font = CreateFontW(-size, 0, 0, 0, weight, 0, 0, 0, DEFAULT_CHARSET, 0, 0, CLEARTYPE_QUALITY, 0, L"Segoe UI");
        HGDIOBJ old = SelectObject(dc, font);
        SetTextColor(dc, color);
        RECT t = {unit, top, r.right - unit, r.bottom};
        DrawTextW(dc, s.c_str(), -1, &t, DT_CENTER | DT_WORDBREAK | DT_NOPREFIX);
        SelectObject(dc, old);
        DeleteObject(font);
    };
    line(noticeTitle, unit, unit * 2, FW_SEMIBOLD, RGB(245, 184, 0));
    line(noticeText, unit * 4, unit * 3 / 2, FW_NORMAL, RGB(232, 240, 243));
    EndPaint(w, &ps);
    return 0;
}

BOOL CALLBACK largestWindow(HWND w, LPARAM out)
{
    DWORD pid = 0;
    GetWindowThreadProcessId(w, &pid);
    wchar_t name[32] = L"";
    GetClassNameW(w, name, 32);
    if (pid != GetCurrentProcessId() || !IsWindowVisible(w) || GetWindow(w, GW_OWNER) || wcscmp(name, L"ETS2EconomyNotice") == 0) return TRUE;
    HWND *best = reinterpret_cast<HWND *>(out);
    RECT a = {}, b = {};
    GetWindowRect(w, &a);
    if (*best) GetWindowRect(*best, &b);
    if (!*best || static_cast<long long>(a.right - a.left) * (a.bottom - a.top) > static_cast<long long>(b.right - b.left) * (b.bottom - b.top)) *best = w;
    return TRUE;
}

HWND gameWindow()
{
    HWND w = nullptr;
    EnumWindows(largestWindow, reinterpret_cast<LPARAM>(&w));
    return w;
}

/**
 * En las partidas de la web lo que se puede conducir lo decide el cliente. Si se cierra, da ALONE_MS para volver a abrirlo (también para
 * que termine de actualizarse o se recupere de un fallo) y después guarda y cierra el juego como el aspa de su ventana. Nunca lo fuerza, y
 * con un perfil que no sea el de la web no hace nada.
 */
DWORD WINAPI guard(LPVOID)
{
    const WORD language = PRIMARYLANGID(GetUserDefaultUILanguage());
    const bool es = language == LANG_SPANISH || language == LANG_CATALAN || language == LANG_GALICIAN || language == LANG_BASQUE;
    HINSTANCE self = nullptr;
    GetModuleHandleExW(GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT, reinterpret_cast<LPCWSTR>(&noticeProc), &self);
    WNDCLASSW c = {};
    c.lpfnWndProc = noticeProc;
    c.hInstance = self;
    c.lpszClassName = L"ETS2EconomyNotice";
    RegisterClassW(&c);
    HWND notice = nullptr;
    ULONGLONG gone = 0, saved = 0, closed = 0;
    for (;;) {
        const DWORD woken = MsgWaitForMultipleObjects(1, &guardStop, FALSE, 500, QS_ALLINPUT);
        if (woken == WAIT_OBJECT_0) break;
        MSG m;
        while (PeekMessageW(&m, nullptr, 0, 0, PM_REMOVE)) DispatchMessageW(&m);
        if (woken != WAIT_TIMEOUT) continue;

        const ULONGLONG now = GetTickCount64();
        if (!ownProfile || clientOpen()) {
            if (notice) DestroyWindow(notice);
            notice = nullptr;
            gone = saved = closed = 0;
            continue;
        }
        if (!gone) gone = now;
        const ULONGLONG away = now - gone;
        if (away < NOTICE_MS) continue;
        const ULONGLONG left = away < ALONE_MS ? (ALONE_MS - away + 999) / 1000 : 0;
        noticeTitle = es ? L"ETS2 Economy está cerrado" : L"ETS2 Economy is closed";
        if (left) {
            wchar_t clock[16];
            swprintf(clock, 16, L"%u:%02u", static_cast<unsigned>(left / 60), static_cast<unsigned>(left % 60));
            noticeText = es ? std::wstring(L"Ábrelo para seguir jugando. Si no, la partida se guardará y ETS2 se cerrará en ") + clock + L"."
                : std::wstring(L"Open it to keep playing. Otherwise your game will be saved and ETS2 will close in ") + clock + L".";
        } else noticeText = es ? L"Guardando la partida y cerrando ETS2…" : L"Saving your game and closing ETS2…";

        HWND game = gameWindow();
        if (!notice && game) {
            RECT r;
            GetWindowRect(game, &r);
            const int h = (r.bottom - r.top) / 6, w = h * 5;
            notice = CreateWindowExW(WS_EX_TOPMOST | WS_EX_TOOLWINDOW | WS_EX_NOACTIVATE | WS_EX_TRANSPARENT | WS_EX_LAYERED, c.lpszClassName, L"ETS2 Economy", WS_POPUP,
                (r.left + r.right - w) / 2, r.top + h / 2, w, h, nullptr, nullptr, self, nullptr);
            if (notice) {
                SetLayeredWindowAttributes(notice, 0, 240, LWA_ALPHA);
                ShowWindow(notice, SW_SHOWNOACTIVATE);
                MessageBeep(MB_ICONEXCLAMATION);
            }
        }
        if (notice) InvalidateRect(notice, nullptr, FALSE);
        if (left) continue;
        if (!saved) {
            // Además de este guardado, el juego hace otro al salir
            if (HANDLE e = OpenEventW(EVENT_MODIFY_STATE, FALSE, buttons[0].event)) {
                SetEvent(e);
                CloseHandle(e);
            }
            saved = now;
        } else if (game && (closed ? now - closed > AGAIN_MS : now - saved > SAVE_MS)) {
            log("[ETS2 Economy] el programa no esta abierto: se cierra el juego");
            PostMessageW(game, WM_CLOSE, 0, 0);
            closed = now;
        }
    }
    if (notice) DestroyWindow(notice);
    UnregisterClassW(c.lpszClassName, self);
    return 0;
}

void startGuard()
{
    ownProfile = 0;
    guardStop = CreateEventW(nullptr, TRUE, FALSE, nullptr);
    if (guardStop) guardThread = CreateThread(nullptr, 0, guard, nullptr, 0, nullptr);
}

void stopGuard()
{
    if (guardStop) SetEvent(guardStop);
    if (guardThread) {
        WaitForSingleObject(guardThread, INFINITE);
        CloseHandle(guardThread);
    }
    if (guardStop) CloseHandle(guardStop);
    guardThread = guardStop = nullptr;
}

/**
 * Aparta la DLL de la carpeta plugins en cuanto está cargada. Con el acceso controlado a carpetas de Windows activo, un juego que
 * lleve dentro una DLL desconocida no puede guardar en Documentos, así que no debe quedar ahí para las partidas normales.
 */
void moveAside()
{
    HMODULE self = nullptr;
    wchar_t path[MAX_PATH];
    if (!GetModuleHandleExW(GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT, reinterpret_cast<LPCWSTR>(&moveAside), &self)) return;
    const DWORD n = GetModuleFileNameW(self, path, MAX_PATH);
    if (n > 0 && n < MAX_PATH) MoveFileExW(path, (std::wstring(path) + L".off").c_str(), MOVEFILE_REPLACE_EXISTING);
}

bool openOutput()
{
    wchar_t base[MAX_PATH];
    const DWORD n = GetEnvironmentVariableW(L"LOCALAPPDATA", base, MAX_PATH);
    if (n == 0 || n >= MAX_PATH) return false;
    std::wstring dir = std::wstring(base) + L"\\ETS2Economy";
    CreateDirectoryW(dir.c_str(), nullptr);
    dir += L"\\telemetry";
    CreateDirectoryW(dir.c_str(), nullptr);
    const std::wstring file = dir + L"\\" + std::to_wstring(static_cast<long long>(time(nullptr))) + L"-" + std::to_wstring(GetCurrentProcessId()) + L".jsonl";
    out = _wfsopen(file.c_str(), L"ab", _SH_DENYWR);
    return out != nullptr;
}

} // namespace

SCSAPI_RESULT scs_telemetry_init(const scs_u32_t version, const scs_telemetry_init_params_t *const params)
{
    if (version != SCS_TELEMETRY_VERSION_1_01) return SCS_RESULT_unsupported;
    const auto *p = static_cast<const scs_telemetry_init_params_v101_t *>(params);
    if (strcmp(p->common.game_id, SCS_GAME_ID_EUT2) != 0) return SCS_RESULT_unsupported;
    moveAside();
    gameLog = p->common.log;
    st = State();
    lastSample = 0;
    const std::wstring home = webHome();
    gameLogPath = home.empty() ? L"" : home + L"\\Euro Truck Simulator 2\\game.log.txt";
    gameLogPos = 0;
    gameLogRest.clear();
    profile.clear();
    if (!openOutput()) {
        log("[ETS2 Economy] no se pudo crear el fichero de telemetria");
        gameLog = nullptr;
        return SCS_RESULT_generic_error;
    }
    const bool ok = p->register_for_event(SCS_TELEMETRY_EVENT_frame_end, onFrameEnd, nullptr) == SCS_RESULT_ok
        && p->register_for_event(SCS_TELEMETRY_EVENT_paused, onPause, nullptr) == SCS_RESULT_ok
        && p->register_for_event(SCS_TELEMETRY_EVENT_started, onPause, nullptr) == SCS_RESULT_ok
        && p->register_for_event(SCS_TELEMETRY_EVENT_configuration, onConfiguration, nullptr) == SCS_RESULT_ok
        && p->register_for_event(SCS_TELEMETRY_EVENT_gameplay, onGameplay, nullptr) == SCS_RESULT_ok;
    if (!ok) {
        // si init falla, el juego quita los registros por su cuenta
        fclose(out);
        out = nullptr;
        gameLog = nullptr;
        return SCS_RESULT_generic_error;
    }
    const scs_u32_t none = SCS_TELEMETRY_CHANNEL_FLAG_none;
    p->register_for_channel(SCS_TELEMETRY_CHANNEL_game_time, SCS_U32_NIL, SCS_VALUE_TYPE_u32, none, storeTime, nullptr);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_world_placement, SCS_U32_NIL, SCS_VALUE_TYPE_dplacement, none, storePlacement, nullptr);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_speed, SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, &st.speed);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_odometer, SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, &st.odometer);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_fuel, SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, &st.fuel);
    p->register_for_channel(SCS_TELEMETRY_JOB_CHANNEL_cargo_damage, SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, &st.cargoDamage);
    const struct { const char *name; float *to; } floats[] = {
        {SCS_TELEMETRY_CHANNEL_local_scale, &st.scale},
        {SCS_TELEMETRY_TRUCK_CHANNEL_navigation_speed_limit, &st.limit},
        {SCS_TELEMETRY_TRUCK_CHANNEL_cruise_control, &st.cruise},
        {SCS_TELEMETRY_TRUCK_CHANNEL_engine_rpm, &st.rpm},
        {SCS_TELEMETRY_TRUCK_CHANNEL_fuel_range, &st.range},
        {SCS_TELEMETRY_TRUCK_CHANNEL_navigation_distance, &st.navDistance},
        {SCS_TELEMETRY_TRUCK_CHANNEL_navigation_time, &st.navTime},
        {SCS_TELEMETRY_TRUCK_CHANNEL_wear_engine, &st.wear[0]},
        {SCS_TELEMETRY_TRUCK_CHANNEL_wear_transmission, &st.wear[1]},
        {SCS_TELEMETRY_TRUCK_CHANNEL_wear_cabin, &st.wear[2]},
        {SCS_TELEMETRY_TRUCK_CHANNEL_wear_chassis, &st.wear[3]},
        {SCS_TELEMETRY_TRUCK_CHANNEL_wear_wheels, &st.wear[4]},
    };
    for (const auto &c : floats) p->register_for_channel(c.name, SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, c.to);
    for (int t = 0; t < TRAILERS; ++t) {
        const std::string prefix = "trailer." + std::to_string(t) + ".";
        p->register_for_channel((prefix + "connected").c_str(), SCS_U32_NIL, SCS_VALUE_TYPE_bool, none, storeBool, &st.trailer[t]);
        const char *const parts[] = {"wear.body", "wear.chassis", "wear.wheels"};
        for (int i = 0; i < 3; ++i) p->register_for_channel((prefix + parts[i]).c_str(), SCS_U32_NIL, SCS_VALUE_TYPE_float, none, storeFloat, &st.trailerWear[t][i]);
    }
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_displayed_gear, SCS_U32_NIL, SCS_VALUE_TYPE_s32, none, storeInt, &st.gear);
    p->register_for_channel(SCS_TELEMETRY_CHANNEL_next_rest_stop, SCS_U32_NIL, SCS_VALUE_TYPE_s32, none, storeInt, &st.restStop);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_parking_brake, SCS_U32_NIL, SCS_VALUE_TYPE_bool, none, storeBool, &st.parking);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_engine_enabled, SCS_U32_NIL, SCS_VALUE_TYPE_bool, none, storeBool, &st.engine);
    p->register_for_channel(SCS_TELEMETRY_TRUCK_CHANNEL_fuel_warning, SCS_U32_NIL, SCS_VALUE_TYPE_bool, none, storeBool, &st.fuelWarning);
    openLive();
    if (!home.empty()) startGuard();
    log("[ETS2 Economy] telemetria activa");
    return SCS_RESULT_ok;
}

SCSAPI_VOID scs_telemetry_shutdown(void)
{
    stopGuard();
    closeLive();
    if (out) fclose(out);
    out = nullptr;
    gameLog = nullptr;
}

SCSAPI_RESULT scs_input_init(const scs_u32_t version, const scs_input_init_params_t *const params)
{
    if (version != SCS_INPUT_VERSION_1_00) return SCS_RESULT_unsupported;
    const auto *p = static_cast<const scs_input_init_params_v100_t *>(params);
    // Solo en las partidas abiertas con «Jugar»
    if (strcmp(p->common.game_id, SCS_GAME_ID_EUT2) != 0 || webHome().empty()) return SCS_RESULT_unsupported;
    scs_input_device_input_t inputs[2] = {};
    for (int i = 0; i < 2; ++i) {
        inputs[i].name = buttons[i].name;
        inputs[i].display_name = buttons[i].label;
        inputs[i].value_type = SCS_VALUE_TYPE_bool;
    }
    scs_input_device_t device = {};
    device.name = "ets2economy";
    device.display_name = "ETS2 Economy";
    device.type = SCS_INPUT_DEVICE_TYPE_semantical;
    device.input_count = 2;
    device.inputs = inputs;
    device.input_event_callback = onInput;
    if (p->register_device(&device) != SCS_RESULT_ok) {
        if (p->common.log) p->common.log(SCS_LOG_TYPE_message, "[ETS2 Economy] sin guardado ni carga rapidos");
        return SCS_RESULT_generic_error;
    }
    for (Button &b : buttons) {
        b.asked = 0;
        b.down = false;
        b.request = CreateEventW(nullptr, FALSE, FALSE, b.event);
    }
    inputReady = true;
    return SCS_RESULT_ok;
}

SCSAPI_VOID scs_input_shutdown(void)
{
    inputReady = false;
    for (Button &b : buttons) {
        if (b.request) CloseHandle(b.request);
        b.request = nullptr;
    }
}
