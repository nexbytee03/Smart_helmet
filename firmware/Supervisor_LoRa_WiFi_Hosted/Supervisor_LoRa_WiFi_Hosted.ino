
#include <Arduino.h>
#include <SPI.h>
#include <LoRa.h>
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <time.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <math.h>
#include <stdlib.h>

// ========== WIFI CONFIGURATION ==========

#include "secrets.h"


// ========== HOSTED BACKEND API ==========

const char* API_URL =
  "https://nexbyte.alwaysdata.net/api/readings";

const char* VOICE_GET_URL =
  "https://nexbyte.alwaysdata.net/api/get_voice_messages.php";

const char* VOICE_ACK_URL =
  "https://nexbyte.alwaysdata.net/api/ack_voice_message.php";



// ========== TLS CERTIFICATES ==========

static const char HOST_CA[] = R"PEM(
-----BEGIN CERTIFICATE-----
MIIFazCCA1OgAwIBAgIRAIIQz7DSQONZRGPgu2OCiwAwDQYJKoZIhvcNAQELBQAw
TzELMAkGA1UEBhMCVVMxKTAnBgNVBAoTIEludGVybmV0IFNlY3VyaXR5IFJlc2Vh
cmNoIEdyb3VwMRUwEwYDVQQDEwxJU1JHIFJvb3QgWDEwHhcNMTUwNjA0MTEwNDM4
WhcNMzUwNjA0MTEwNDM4WjBPMQswCQYDVQQGEwJVUzEpMCcGA1UEChMgSW50ZXJu
ZXQgU2VjdXJpdHkgUmVzZWFyY2ggR3JvdXAxFTATBgNVBAMTDElTUkcgUm9vdCBY
MTCCAiIwDQYJKoZIhvcNAQEBBQADggIPADCCAgoCggIBAK3oJHP0FDfzm54rVygc
h77ct984kIxuPOZXoHj3dcKi/vVqbvYATyjb3miGbESTtrFj/RQSa78f0uoxmyF+
0TM8ukj13Xnfs7j/EvEhmkvBioZxaUpmZmyPfjxwv60pIgbz5MDmgK7iS4+3mX6U
A5/TR5d8mUgjU+g4rk8Kb4Mu0UlXjIB0ttov0DiNewNwIRt18jA8+o+u3dpjq+sW
T8KOEUt+zwvo/7V3LvSye0rgTBIlDHCNAymg4VMk7BPZ7hm/ELNKjD+Jo2FR3qyH
B5T0Y3HsLuJvW5iB4YlcNHlsdu87kGJ55tukmi8mxdAQ4Q7e2RCOFvu396j3x+UC
B5iPNgiV5+I3lg02dZ77DnKxHZu8A/lJBdiB3QW0KtZB6awBdpUKD9jf1b0SHzUv
KBds0pjBqAlkd25HN7rOrFleaJ1/ctaJxQZBKT5ZPt0m9STJEadao0xAH0ahmbWn
OlFuhjuefXKnEgV4We0+UXgVCwOPjdAvBbI+e0ocS3MFEvzG6uBQE3xDk3SzynTn
jh8BCNAw1FtxNrQHusEwMFxIt4I7mKZ9YIqioymCzLq9gwQbooMDQaHWBfEbwrbw
qHyGO0aoSCqI3Haadr8faqU9GY/rOPNk3sgrDQoo//fb4hVC1CLQJ13hef4Y53CI
rU7m2Ys6xt0nUW7/vGT1M0NPAgMBAAGjQjBAMA4GA1UdDwEB/wQEAwIBBjAPBgNV
HRMBAf8EBTADAQH/MB0GA1UdDgQWBBR5tFnme7bl5AFzgAiIyBpY9umbbjANBgkq
hkiG9w0BAQsFAAOCAgEAVR9YqbyyqFDQDLHYGmkgJykIrGF1XIpu+ILlaS/V9lZL
ubhzEFnTIZd+50xx+7LSYK05qAvqFyFWhfFQDlnrzuBZ6brJFe+GnY+EgPbk6ZGQ
3BebYhtF8GaV0nxvwuo77x/Py9auJ/GpsMiu/X1+mvoiBOv/2X/qkSsisRcOj/KK
NFtY2PwByVS5uCbMiogziUwthDyC3+6WVwW6LLv3xLfHTjuCvjHIInNzktHCgKQ5
ORAzI4JMPJ+GslWYHb4phowim57iaztXOoJwTdwJx4nLCgdNbOhdjsnvzqvHu7Ur
TkXWStAmzOVyyghqpZXjFaH3pO3JLF+l+/+sKAIuvtd7u+Nxe5AW0wdeRlN8NwdC
jNPElpzVmbUq4JUagEiuTDkHzsxHpFKVK7q4+63SM1N95R1NbdWhscdCb+ZAJzVc
oyi3B43njTOQ5yOf+1CceWxG1bQVs5ZufpsMljq4Ui0/1lvh+wjChP4kqKOJ2qxq
4RgqsahDYVvTH9w7jXbyLeiNdd8XM2w9U/t7y0Ff/9yi0GE44Za4rF2LN9d11TPA
mRGunUHBcnWEvgJBQl9nJEiU0Zsnvgc/ubhPgXRR4Xq37Z0j4r7g1SgEEzwxA57d
emyPxgcYxn/eR44/KJ4EBs+lVDR3veyJm+kXQ99b21/+jh5Xos1AnX5iItreGCc=
-----END CERTIFICATE-----
-----BEGIN CERTIFICATE-----
MIICGzCCAaGgAwIBAgIQQdKd0XLq7qeAwSxs6S+HUjAKBggqhkjOPQQDAzBPMQsw
CQYDVQQGEwJVUzEpMCcGA1UEChMgSW50ZXJuZXQgU2VjdXJpdHkgUmVzZWFyY2gg
R3JvdXAxFTATBgNVBAMTDElTUkcgUm9vdCBYMjAeFw0yMDA5MDQwMDAwMDBaFw00
MDA5MTcxNjAwMDBaME8xCzAJBgNVBAYTAlVTMSkwJwYDVQQKEyBJbnRlcm5ldCBT
ZWN1cml0eSBSZXNlYXJjaCBHcm91cDEVMBMGA1UEAxMMSVNSRyBSb290IFgyMHYw
EAYHKoZIzj0CAQYFK4EEACIDYgAEzZvVn4CDCuwJSvMWSj5cz3es3mcFDR0HttwW
+1qLFNvicWDEukWVEYmO6gbf9yoWHKS5xcUy4APgHoIYOIvXRdgKam7mAHf7AlF9
ItgKbppbd9/w+kHsOdx1ymgHDB/qo0IwQDAOBgNVHQ8BAf8EBAMCAQYwDwYDVR0T
AQH/BAUwAwEB/zAdBgNVHQ4EFgQUfEKWrt5LSDv6kviejM9ti6lyN5UwCgYIKoZI
zj0EAwMDaAAwZQIwe3lORlCEwkSHRhtFcP9Ymd70/aTSVaYgLXTWNLxBo1BfASdW
tL4ndQavEi51mI38AjEAi/V3bNTIZargCyzuFJ0nN6T5U6VR5CmD1/iQMVtCnwr1
/q4AaOeMSQ+2b1tbFfLn
-----END CERTIFICATE-----
)PEM";

// ========== SUPERVISOR LORA PINS ==========

#define LORA_SCK  18
#define LORA_MISO 19
#define LORA_MOSI 23
#define LORA_SS   5
#define LORA_RST  14
#define LORA_DIO0 26

// ========== WIFI SETTINGS ==========

unsigned long lastWiFiAttempt = 0;

const unsigned long WIFI_RETRY_INTERVAL = 10000;

// ========== MULTI-HELMET SETTINGS ==========

const int MAX_HELMETS = 50;

const unsigned long VOICE_CACHE_TIMEOUT = 5000;

struct HelmetState {
  String serialNumber;
  String pendingVoiceId;
  String pendingVoiceText;
  unsigned long voiceFetchedAt;
  String lastAckId;
  String lastAckStatus;
  unsigned long lastSeen;
};

HelmetState helmets[MAX_HELMETS];

int helmetCount = 0;

// ========== HTTPS CONFIGURATION ==========

bool prepareHTTPS(WiFiClientSecure& client) {

  if (time(nullptr) < 1767225600) {
    Serial.println("Waiting for internet clock synchronization.");
    return false;
  }

  client.setCACert(HOST_CA);
  client.setHandshakeTimeout(15);

  return true;
}

void configureHTTP(HTTPClient& http) {

  http.setConnectTimeout(10000);
  http.setTimeout(10000);
  http.setReuse(false);

  http.addHeader("X-API-Key", API_KEY);
}

void printTLSError(WiFiClientSecure& client, int code) {

  char tlsError[256] = {0};

  int tlsCode = client.lastError(
    tlsError, sizeof(tlsError)
  );

  Serial.print("HTTP Error: ");
  Serial.println(HTTPClient::errorToString(code));

  Serial.print("TLS Error Code: ");
  Serial.println(tlsCode);

  Serial.print("TLS Error Details: ");
  Serial.println(tlsError);

  Serial.print("ESP32 Unix Time: ");
  Serial.println((long)time(nullptr));

  Serial.print("Free Heap: ");
  Serial.println(ESP.getFreeHeap());

  Serial.print("WiFi RSSI: ");
  Serial.println(WiFi.RSSI());

  IPAddress serverIP;

  if (WiFi.hostByName(
      "nexbyte.alwaysdata.net", serverIP)) {

    Serial.print("Server IP: ");
    Serial.println(serverIP);

  } else {

    Serial.println("DNS resolution failed.");
  }
}

// ========== VALIDATE HELMET SERIAL ==========

bool validSerial(String serial) {

  if (serial.length() == 0 ||
      serial.length() > 50) {
    return false;
  }

  for (unsigned int i = 0;
       i < serial.length(); i++) {

    char c = serial[i];

    bool valid =
      (c >= 'A' && c <= 'Z') ||
      (c >= 'a' && c <= 'z') ||
      (c >= '0' && c <= '9') ||
      c == '_' ||
      c == '-';

    if (!valid) return false;
  }

  return true;
}

// ========== FIND HELMET ==========

int findHelmet(String serial) {

  for (int i = 0; i < helmetCount; i++) {

    if (helmets[i].serialNumber == serial) {
      return i;
    }
  }

  return -1;
}

// ========== ADD VERIFIED HELMET ==========

int addHelmet(String serial) {

  int existing = findHelmet(serial);

  if (existing >= 0) {
    return existing;
  }

  if (helmetCount >= MAX_HELMETS) {

    Serial.println("Helmet tracking capacity reached.");
    return -1;
  }

  int index = helmetCount++;

  helmets[index].serialNumber = serial;
  helmets[index].pendingVoiceId = "";
  helmets[index].pendingVoiceText = "";
  helmets[index].voiceFetchedAt = 0;
  helmets[index].lastAckId = "";
  helmets[index].lastAckStatus = "";
  helmets[index].lastSeen = millis();

  Serial.println();
  Serial.println("[ NEW HELMET RECOGNIZED ]");

  Serial.print("Helmet serial: ");
  Serial.println(serial);

  Serial.print("Tracked helmets: ");
  Serial.println(helmetCount);

  return index;
}

// ========== EXTRACT LORA VALUES ==========

String getValue(String data, String key) {

  String searchKey = key + "=";

  int start = data.indexOf(searchKey);

  while (start >= 0) {

    if (start == 0 ||
        data.charAt(start - 1) == ',') {

      start += searchKey.length();

      int end = data.indexOf(',', start);

      if (end == -1) {
        end = data.length();
      }

      return data.substring(start, end);
    }

    start = data.indexOf(searchKey, start + 1);
  }

  return "N/A";
}

// ========== JSON NUMBER VALIDATION ==========

String jsonNumber(String value) {

  value.trim();

  if (value.length() == 0 ||
      value == "N/A") {
    return "null";
  }

  const char* start = value.c_str();

  char* end;

  double number = strtod(start, &end);

  if (end == start ||
      *end != '\0' ||
      !isfinite(number) ||
      fabs(number) > 1e9) {

    return "null";
  }

  return String(number, 3);
}

// ========== GAS ADC VALIDATION ==========

String jsonGasLevel(String value) {

  value.trim();

  if (value.length() == 0 ||
      value == "N/A") {
    return "null";
  }

  const char* start = value.c_str();

  char* end;

  long number = strtol(start, &end, 10);

  if (end == start ||
      *end != '\0' ||
      number < 0 ||
      number > 4095) {

    return "null";
  }

  return String(number);
}

// ========== HUMIDITY VALIDATION ==========

String jsonHumidity(String value) {

  String result = jsonNumber(value);

  if (result == "null") {
    return "null";
  }

  float humidity = result.toFloat();

  if (humidity < 0 || humidity > 100) {
    return "null";
  }

  return result;
}

// ========== BOOLEAN CONVERSION ==========

String jsonFlag(String value) {

  if (value == "1") return "true";
  if (value == "0") return "false";

  return "null";
}

String yesNo(String value) {

  if (value == "1") return "YES";
  if (value == "0") return "NO";

  return "UNKNOWN";
}

// ========== INITIALIZE WIFI ==========

void initializeWiFi() {

  Serial.println();
  Serial.println("Connecting to WiFi...");

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  lastWiFiAttempt = millis();
}

// ========== MAINTAIN WIFI ==========

void maintainWiFi() {

  static bool previouslyConnected = false;

  if (WiFi.status() == WL_CONNECTED) {

    if (!previouslyConnected) {

      Serial.println();
      Serial.println("WiFi CONNECTED!");

      Serial.print("Supervisor IP: ");
      Serial.println(WiFi.localIP());

      configTime(
        0, 0,
        "pool.ntp.org",
        "time.google.com",
        "time.cloudflare.com"
      );

      previouslyConnected = true;
    }

    return;
  }

  if (previouslyConnected) {

    Serial.println("WiFi connection lost!");

    previouslyConnected = false;
  }

  if (millis() - lastWiFiAttempt >=
      WIFI_RETRY_INTERVAL) {

    lastWiFiAttempt = millis();

    Serial.println("Retrying WiFi connection...");

    WiFi.reconnect();
  }
}

// ========== CREATE SENSOR JSON ==========

String dashboardSerial(const String& radioSerial) {
  if (radioSerial == "DEMO-H01") return "HELMET-01";
  return radioSerial;
}

String createJSON(String data, String serial) {

  String json = "{";

  json.reserve(650);

  json += "\"serial_number\":\"";
  json += dashboardSerial(serial);
  json += "\"";

  json += ",\"temperature\":";
  json += jsonNumber(getValue(data, "T"));

  json += ",\"humidity\":";
  json += jsonHumidity(getValue(data, "H"));

  json += ",\"gas_level\":";
  json += jsonGasLevel(getValue(data, "GA"));

  json += ",\"acceleration_x\":";
  json += jsonNumber(getValue(data, "AX"));

  json += ",\"acceleration_y\":";
  json += jsonNumber(getValue(data, "AY"));

  json += ",\"acceleration_z\":";
  json += jsonNumber(getValue(data, "AZ"));

  json += ",\"gyro_x\":";
  json += jsonNumber(getValue(data, "GX"));

  json += ",\"gyro_y\":";
  json += jsonNumber(getValue(data, "GY"));

  json += ",\"gyro_z\":";
  json += jsonNumber(getValue(data, "GZ"));

  json += ",\"gas_detected\":";
  json += jsonFlag(getValue(data, "GAL"));

  json += ",\"temperature_detected\":";
  json += jsonFlag(getValue(data, "TA"));

  json += ",\"flame_detected\":";
  json += jsonFlag(getValue(data, "FAL"));

  json += ",\"fall_detected\":";
  json += jsonFlag(getValue(data, "FALL"));

  json += ",\"helmet_worn\":";
  json += jsonFlag(getValue(data, "W"));

  json += ",\"sos_pressed\":";
  json += jsonFlag(getValue(data, "SOS"));

  json += ",\"battery_percentage\":null";
  json += ",\"humidity_detected\":null";
  json += ",\"impact_detected\":null";

  json += "}";

  return json;
}

// ========== SEND DATA TO HOSTED BACKEND ==========

bool sendToAPI(String data, String serial) {

  if (WiFi.status() != WL_CONNECTED) {

    Serial.println("WiFi unavailable.");
    return false;
  }

  String payload = createJSON(data, serial);

  Serial.println();
  Serial.println("[ BACKEND API CONNECTION ]");

  Serial.print("Helmet: ");
  Serial.println(serial);

  Serial.print("API URL: ");
  Serial.println(API_URL);

  Serial.println("Sending JSON payload:");
  Serial.println(payload);

  WiFiClientSecure client;

  if (!prepareHTTPS(client)) {
    return false;
  }

  HTTPClient http;

  if (!http.begin(client, API_URL)) {

    Serial.println("HTTP initialization failed!");

    return false;
  }

  configureHTTP(http);

  http.addHeader(
    "Content-Type",
    "application/json"
  );

  int httpCode = http.POST(payload);

  Serial.print("HTTP Response Code: ");
  Serial.println(httpCode);

  if (httpCode > 0) {

    Serial.print("Server Response: ");
    Serial.println(http.getString());

  } else {

    printTLSError(client, httpCode);
  }

  http.end();

  if (httpCode == 201) {

    Serial.println("SUCCESS: Reading saved to MySQL!");

    return true;
  }

  if (httpCode == 404) {

    Serial.println(
      "ERROR: Helmet is not registered in database."
    );

  } else if (httpCode == 401) {

    Serial.println("ERROR: Invalid API key.");

  } else if (httpCode == 400) {

    Serial.println("ERROR: Invalid sensor data.");

  } else if (httpCode == 503) {

    Serial.println("ERROR: Backend unavailable.");
  }

  return false;
}

// ========== DISPLAY SENSOR DATA ==========

void displayHelmetData(String data, String serial) {

  Serial.println();
  Serial.println("========================================");
  Serial.println("       SMART SAFETY HELMET DATA");
  Serial.println("========================================");

  Serial.print("Helmet ID: ");
  Serial.println(serial);

  Serial.print("Packet Number: ");
  Serial.println(getValue(data, "SEQ"));

  Serial.println();
  Serial.println("[ TEMPERATURE & HUMIDITY ]");

  Serial.print("Temperature: ");
  Serial.print(getValue(data, "T"));
  Serial.println(" C");

  Serial.print("Humidity: ");
  Serial.print(getValue(data, "H"));
  Serial.println(" %");

  Serial.print("Temperature Alert: ");
  Serial.println(yesNo(getValue(data, "TA")));

  Serial.println();
  Serial.println("[ FLAME DETECTION ]");

  Serial.print("Flame Digital Output: ");
  Serial.println(getValue(data, "FD"));

  Serial.print("Flame Analog Reading: ");
  Serial.println(getValue(data, "FA"));

  Serial.print("Flame Alert: ");
  Serial.println(yesNo(getValue(data, "FAL")));

  Serial.println();
  Serial.println("[ MQ-4 GAS MONITORING ]");

  Serial.print("Gas Digital Output: ");
  Serial.println(getValue(data, "GD"));

  Serial.print("Gas Analog Reading: ");
  Serial.println(getValue(data, "GA"));

  Serial.print("Gas Alert: ");
  Serial.println(yesNo(getValue(data, "GAL")));

  Serial.println();
  Serial.println("[ HELMET WEARING STATUS ]");

  Serial.print("IR Raw Value: ");
  Serial.println(getValue(data, "IR"));

  Serial.print("Helmet Worn: ");
  Serial.println(yesNo(getValue(data, "W")));

  Serial.println();
  Serial.println("[ MPU6050 MOTION SENSOR ]");

  Serial.println("Acceleration (m/s^2):");

  Serial.print("X: ");
  Serial.println(getValue(data, "AX"));

  Serial.print("Y: ");
  Serial.println(getValue(data, "AY"));

  Serial.print("Z: ");
  Serial.println(getValue(data, "AZ"));

  Serial.print("Total Acceleration: ");
  Serial.println(getValue(data, "ACC"));

  Serial.println("Angular Velocity (rad/s):");

  Serial.print("X: ");
  Serial.println(getValue(data, "GX"));

  Serial.print("Y: ");
  Serial.println(getValue(data, "GY"));

  Serial.print("Z: ");
  Serial.println(getValue(data, "GZ"));

  Serial.print("Fall Detected: ");
  Serial.println(yesNo(getValue(data, "FALL")));

  Serial.println();
  Serial.println("[ EMERGENCY SOS BUTTON ]");

  Serial.print("SOS Activated: ");
  Serial.println(yesNo(getValue(data, "SOS")));

  Serial.println();
  Serial.println("[ OVERALL SAFETY STATUS ]");

  Serial.print("Hazard Detected: ");
  Serial.println(yesNo(getValue(data, "HAZ")));

  Serial.print("Alarm Active: ");
  Serial.println(yesNo(getValue(data, "ALM")));

  Serial.println();
  Serial.println("[ LORA CONNECTION ]");

  Serial.print("RSSI: ");
  Serial.print(LoRa.packetRssi());
  Serial.println(" dBm");

  Serial.print("SNR: ");
  Serial.print(LoRa.packetSnr());
  Serial.println(" dB");

  Serial.println("========================================");
}

// ========== FETCH TARGETED VOICE MESSAGE ==========

void fetchVoiceMessage(int index) {

  if (index < 0 || index >= helmetCount) {
    return;
  }

  HelmetState& helmet = helmets[index];

  helmet.pendingVoiceId = "";
  helmet.pendingVoiceText = "";

  if (WiFi.status() != WL_CONNECTED) {
    return;
  }

  WiFiClientSecure client;

  if (!prepareHTTPS(client)) {
    return;
  }

  HTTPClient http;

  String url = String(VOICE_GET_URL);

  url += "?serial_number=";
  url += dashboardSerial(helmet.serialNumber);

  if (!http.begin(client, url)) {
    return;
  }

  configureHTTP(http);

  int code = http.GET();

  if (code == 200) {

    JsonDocument doc;

    DeserializationError error =
      deserializeJson(doc, http.getString());

    if (!error &&
        doc["success"].as<bool>() &&
        doc["count"].as<int>() > 0) {

      String target =
        doc["messages"][0]["serial_number"]
          .as<String>();

      String id =
        doc["messages"][0]["message_id"]
          .as<String>();

      String text =
        doc["messages"][0]["message_text"]
          .as<String>();

      if (target == dashboardSerial(helmet.serialNumber) &&
          id.length() > 0 &&
          id.length() <= 20 &&
          text.length() > 0) {

        String packet =
          String("VOICE|") +
          helmet.serialNumber + "|" +
          id + "|" +
          text;

        if (packet.length() <= 255) {

          helmet.pendingVoiceId = id;
          helmet.pendingVoiceText = text;
          helmet.voiceFetchedAt = millis();

          Serial.println();
          Serial.println("[ VOICE MESSAGE QUEUED ]");

          Serial.print("Target helmet: ");
          Serial.println(target);

          Serial.print("Message ID: ");
          Serial.println(id);

          Serial.print("Message: ");
          Serial.println(text);

        } else {

          Serial.println(
            "ERROR: Voice message exceeds LoRa capacity."
          );
        }
      }
    }

  } else {

    Serial.print("Voice API response: ");
    Serial.println(code);

    if (code < 0) {
      printTLSError(client, code);
    }
  }

  http.end();
}

// ========== TRANSMIT TARGETED VOICE ==========

void transmitVoiceMessage(int index) {

  if (index < 0 || index >= helmetCount) {
    return;
  }

  HelmetState& helmet = helmets[index];

  if (helmet.pendingVoiceId.length() == 0 ||
      helmet.pendingVoiceText.length() == 0) {

    return;
  }

  if (millis() - helmet.voiceFetchedAt >
      VOICE_CACHE_TIMEOUT) {

    helmet.pendingVoiceId = "";
    helmet.pendingVoiceText = "";

    return;
  }

  String packet = "VOICE|";

  packet += helmet.serialNumber;
  packet += "|";
  packet += helmet.pendingVoiceId;
  packet += "|";
  packet += helmet.pendingVoiceText;

  if (packet.length() > 255) {
    return;
  }

  delay(50);

  LoRa.beginPacket();
  LoRa.print(packet);

  int result = LoRa.endPacket();

  LoRa.receive();

  Serial.println();
  Serial.println("[ TARGETED VOICE TRANSMISSION ]");

  Serial.print("Target helmet: ");
  Serial.println(helmet.serialNumber);

  Serial.print("Message ID: ");
  Serial.println(helmet.pendingVoiceId);

  Serial.print("Message: ");
  Serial.println(helmet.pendingVoiceText);

  if (result == 1) {

    Serial.println("Voice packet transmitted.");

    Serial.println(
      "Waiting for helmet acknowledgement."
    );

  } else {

    Serial.println("Voice transmission failed.");
  }

  helmet.pendingVoiceId = "";
  helmet.pendingVoiceText = "";
}

// ========== REPORT VOICE ACKNOWLEDGEMENT ==========

bool reportVoiceStatus(
  int index,
  String messageId,
  String status
) {

  if (index < 0 || index >= helmetCount) {
    return false;
  }

  if (WiFi.status() != WL_CONNECTED) {
    return false;
  }

  if (messageId.length() == 0 ||
      messageId.length() > 20 ||
      messageId == "N/A") {

    return false;
  }

  for (unsigned int i = 0;
       i < messageId.length(); i++) {

    if (messageId[i] < '0' ||
        messageId[i] > '9') {

      return false;
    }
  }

  if (status != "received" &&
      status != "spoken" &&
      status != "failed") {

    return false;
  }

  HelmetState& helmet = helmets[index];

  if (messageId == helmet.lastAckId &&
      status == helmet.lastAckStatus) {

    return true;
  }

  WiFiClientSecure client;

  if (!prepareHTTPS(client)) {
    return false;
  }

  HTTPClient http;

  if (!http.begin(client, VOICE_ACK_URL)) {
    return false;
  }

  configureHTTP(http);

  http.addHeader(
    "Content-Type",
    "application/json"
  );

  JsonDocument doc;

  doc["message_id"] = messageId;
  doc["serial_number"] = dashboardSerial(helmet.serialNumber);
  doc["status"] = status;

  String payload;

  serializeJson(doc, payload);

  int code = http.POST(payload);

  Serial.println();
  Serial.println("[ VOICE ACKNOWLEDGEMENT ]");

  Serial.print("Helmet: ");
  Serial.println(helmet.serialNumber);

  Serial.print("Message ID: ");
  Serial.println(messageId);

  Serial.print("Status: ");
  Serial.println(status);

  Serial.print("HTTP Response: ");
  Serial.println(code);

  if (code > 0) {

    Serial.println(http.getString());

  } else {

    printTLSError(client, code);
  }

  http.end();

  if (code == 200) {

    helmet.lastAckId = messageId;
    helmet.lastAckStatus = status;

    Serial.println(
      "Voice status updated in database."
    );

    return true;
  }

  return false;
}

// ========== SETUP ==========

void setup() {

  Serial.begin(115200);

  delay(1000);

  Serial.println();
  Serial.println("========================================");
  Serial.println(" NEXBYTE HOSTED SUPERVISOR GATEWAY");
  Serial.println(" HTTPS VERSION");
  Serial.println("========================================");

  Serial.print("Backend: ");
  Serial.println(API_URL);

  Serial.println("Starting Supervisor LoRa...");

  SPI.begin(
    LORA_SCK,
    LORA_MISO,
    LORA_MOSI,
    LORA_SS
  );

  LoRa.setPins(
    LORA_SS,
    LORA_RST,
    LORA_DIO0
  );

  if (!LoRa.begin(433E6)) {

    Serial.println("Supervisor LoRa FAILED!");

    while (true) {
      delay(1000);
    }
  }

  LoRa.setSignalBandwidth(125E3);
  LoRa.setSpreadingFactor(7);
  LoRa.setCodingRate4(5);
  LoRa.setSyncWord(0x12);

  LoRa.receive();

  Serial.println("Supervisor LoRa READY!");

  initializeWiFi();

  Serial.println("Multi-helmet support enabled.");
  Serial.println("Targeted voice communication enabled.");
  Serial.println("Waiting for registered helmets...");
}

// ========== MAIN LOOP ==========

void loop() {

  maintainWiFi();

  int packetSize = LoRa.parsePacket();

  if (packetSize <= 0) {

    delay(1);
    return;
  }

  String receivedData = "";

  while (LoRa.available()) {

    receivedData += (char)LoRa.read();
  }

  if (!receivedData.startsWith("ID=")) {

    Serial.println("Unknown LoRa packet.");

    LoRa.receive();

    return;
  }

  String serial = getValue(receivedData, "ID");

  if (!validSerial(serial)) {

    Serial.println("Invalid helmet serial.");

    LoRa.receive();

    return;
  }

  int index = findHelmet(serial);

  String voiceId =
    getValue(receivedData, "VACK");

  String voiceStatus =
    getValue(receivedData, "VSTATUS");

  if (index >= 0) {

    HelmetState& helmet = helmets[index];

    helmet.lastSeen = millis();

    if (helmet.pendingVoiceId == voiceId &&
        (voiceStatus == "received" ||
         voiceStatus == "spoken" ||
         voiceStatus == "failed")) {

      helmet.pendingVoiceId = "";
      helmet.pendingVoiceText = "";
    }

    transmitVoiceMessage(index);
  }

  LoRa.receive();

  displayHelmetData(receivedData, dashboardSerial(serial));

  bool saved = sendToAPI(receivedData, serial);

  if (!saved) {

    if (index >= 0) {

      helmets[index].pendingVoiceId = "";
      helmets[index].pendingVoiceText = "";
    }

    return;
  }

  if (index < 0) {

    index = addHelmet(serial);
  }

  if (index < 0) {
    return;
  }

  reportVoiceStatus(
    index,
    voiceId,
    voiceStatus
  );

  fetchVoiceMessage(index);
}
