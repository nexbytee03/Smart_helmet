
#include <Arduino.h>
#include <Wire.h>
#include <Adafruit_MPU6050.h>
#include <Adafruit_Sensor.h>
#include <DHT.h>
#include <math.h>
#include <SPI.h>
#include <LoRa.h>
#include <ESP8266SAM.h>
#include <AudioOutputI2S.h>
#include <freertos/FreeRTOS.h>
#include <freertos/task.h>
#include <freertos/queue.h>

// ========== SENSOR OBJECTS ==========

Adafruit_MPU6050 mpu;

#define DHTPIN 4
#define DHTTYPE DHT22

DHT dht(DHTPIN, DHTTYPE);

// ========== SENSOR PINS ==========

const int FLAME_DO_PIN = 27;
const int FLAME_AO_PIN = 35;

const int MQ4_AO_PIN = 34;
const int MQ4_DO_PIN = 26;

const int SOS_BUTTON_PIN = 25;
const int LED_PIN = 23;
const int BUZZER_PIN = 18;
const int IR_PIN = 33;

const int MPU_SDA_PIN = 21;
const int MPU_SCL_PIN = 22;

// ========== LORA PINS ==========

#define LORA_SCK  14
#define LORA_MISO 19
#define LORA_MOSI 13
#define LORA_SS   5
#define LORA_RST  15
#define LORA_DIO0 39

#define LORA_FREQUENCY 433E6

// ========== TTS PINS ==========

#define I2S_BCLK 32
#define I2S_LRC  16
#define I2S_DIN  17

// ========== HELMET IDENTIFICATION ==========

const char* HELMET_ID = "DEMO-H01";

bool loraReady = false;
unsigned long packetNumber = 0;

// ========== SETTINGS ==========

const float TEMP_THRESHOLD = 35.0;

// Experimental fall detection settings; validate with recorded trials.
const float FALL_THRESHOLD = 25.0; // m/s^2, impact evidence only
const float FREE_FALL_THRESHOLD = 4.0; // m/s^2
const float FALL_ROTATION_THRESHOLD = 2.0; // rad/s (~115 deg/s)
const float FALL_TILT_THRESHOLD = 45.0; // degrees

const unsigned long MOTION_INTERVAL = 10; // target 100 Hz
const unsigned long FALL_EVENT_WINDOW = 1200;
const unsigned long FALL_SETTLE_WINDOW = 2500;
const unsigned long FALL_STILL_TIME = 700;

const bool BUZZER_ACTIVE_LOW = false;

const unsigned long SENSOR_INTERVAL = 2000;
const unsigned long LORA_TX_INTERVAL = 3000;
const unsigned long LORA_RX_WINDOW = 1800;

const unsigned long FALL_HOLD_TIME = 10000; // allow multiple telemetry opportunities
const unsigned long DEBOUNCE_DELAY = 50;

const unsigned long HAZARD_BEEP_INTERVAL = 1000;
const unsigned long SOS_BEEP_INTERVAL = 200;

// ========== SENSOR VALUES ==========

float temperature = NAN;
float humidity = NAN;

int flameDigital = LOW;
int flameAnalog = 0;

int gasDigital = LOW;
int gasAnalog = 0;

int irState = HIGH;
bool helmetWorn = false;

float ax = 0;
float ay = 0;
float az = 0;

float gx = 0;
float gy = 0;
float gz = 0;

float totalAcceleration = 0;

// ========== ALERT STATES ==========

bool temperatureAlert = false;
bool flameAlert = false;
bool gasAlert = false;

bool fallDetected = false;
bool fallEverDetected = false;

bool sosActive = false;
bool hazardAlert = false;
bool alarmActive = false;

// ========== BUTTON VARIABLES ==========

bool lastButtonReading = HIGH;
bool stableButtonState = HIGH;

unsigned long lastDebounceTime = 0;

// ========== TIMERS ==========

unsigned long lastSensorRead = 0;
unsigned long lastFallTime = 0;
unsigned long beepStartTime = 0;
unsigned long nextTransmission = 0;

int previousAlarmMode = -1;

// ========== LORA STATES ==========

enum RadioState {
  RADIO_IDLE,
  RADIO_RECEIVING
};

RadioState radioState = RADIO_IDLE;

unsigned long receiveWindowStarted = 0;

// ========== AUDIO OBJECTS ==========

AudioOutputI2S* audioOutput = nullptr;
ESP8266SAM* sam = nullptr;

bool audioReady = false;

// ========== VOICE MESSAGE STRUCTURES ==========

struct VoiceMessage {
  char id[21];
  char text[256];
};

struct VoiceResult {
  char id[21];
  bool success;
};

QueueHandle_t voiceQueue = nullptr;
QueueHandle_t voiceResultQueue = nullptr;

String lastVoiceId = "";
String voiceStatus = "";

bool voiceBusy = false;

// ========== BUZZER FUNCTION ==========

void setBuzzer(bool turnOn) {

  if (BUZZER_ACTIVE_LOW) {
    digitalWrite(BUZZER_PIN, turnOn ? LOW : HIGH);
  } else {
    digitalWrite(BUZZER_PIN, turnOn ? HIGH : LOW);
  }
}

// ========== SPEECH TASK ==========

void speechTask(void* parameter) {

  VoiceMessage message;

  while (true) {

    if (xQueueReceive(
          voiceQueue,
          &message,
          portMAX_DELAY
        ) == pdTRUE) {

      Serial.println();
      Serial.println("[ SPEAKING VOICE MESSAGE ]");

      Serial.print("Message ID: ");
      Serial.println(message.id);

      Serial.print("Speaking: ");
      Serial.println(message.text);

      bool success = false;

      if (sam != nullptr && audioOutput != nullptr) {
        success = sam->Say(audioOutput, message.text);
      }

      VoiceResult result = {};

      snprintf(
        result.id,
        sizeof(result.id),
        "%s",
        message.id
      );

      result.success = success;

      if (success) {
        Serial.println("Message completed.");
      } else {
        Serial.println("Speech failed.");
      }

      xQueueSend(
        voiceResultQueue,
        &result,
        portMAX_DELAY
      );
    }
  }
}

// ========== INITIALIZE AUDIO ==========

void initializeAudio() {

  audioOutput = new AudioOutputI2S();

  audioOutput->SetPinout(
    I2S_BCLK,
    I2S_LRC,
    I2S_DIN
  );

  audioOutput->SetGain(0.15);

  sam = new ESP8266SAM();

  sam->SetSpeed(72);
  sam->SetPitch(64);
  sam->SetMouth(128);
  sam->SetThroat(128);

  voiceQueue = xQueueCreate(
    1,
    sizeof(VoiceMessage)
  );

  voiceResultQueue = xQueueCreate(
    1,
    sizeof(VoiceResult)
  );

  if (voiceQueue == nullptr ||
      voiceResultQueue == nullptr) {

    Serial.println(
      "ERROR: Voice queue initialization failed."
    );

    return;
  }

  BaseType_t taskResult =
    xTaskCreatePinnedToCore(
      speechTask,
      "SpeechTask",
      16384,
      nullptr,
      1,
      nullptr,
      0
    );

  if (taskResult != pdPASS) {

    Serial.println(
      "ERROR: Speech task creation failed."
    );

    return;
  }

  audioReady = true;

  Serial.println("Offline TTS READY!");
}

// ========== CHECK SPEECH RESULT ==========

void checkSpeechResult() {

  if (voiceResultQueue == nullptr) {
    return;
  }

  VoiceResult result;

  if (xQueueReceive(
        voiceResultQueue,
        &result,
        0
      ) == pdTRUE) {

    lastVoiceId = String(result.id);

    if (result.success) {
      voiceStatus = "spoken";
    } else {
      voiceStatus = "failed";
    }

    voiceBusy = false;

    Serial.println();
    Serial.println("[ VOICE STATUS UPDATED ]");

    Serial.print("Message ID: ");
    Serial.println(lastVoiceId);

    Serial.print("Status: ");
    Serial.println(voiceStatus);
  }
}

// ========== VALIDATE MESSAGE ID ==========

bool validMessageId(String id) {

  if (id.length() == 0 || id.length() > 20) {
    return false;
  }

  if (id[0] == '0') {
    return false;
  }

  for (unsigned int i = 0; i < id.length(); i++) {

    if (id[i] < '0' || id[i] > '9') {
      return false;
    }
  }

  return true;
}

// ========== PROCESS VOICE PACKET ==========

// Expected format:
// VOICE|DEMO-H01|MESSAGE_ID|MESSAGE_TEXT

void processVoicePacket(String packet) {

  if (!packet.startsWith("VOICE|")) {

    Serial.println(
      "Ignored: Not a voice packet."
    );

    return;
  }

  int firstSeparator = packet.indexOf('|');

  int secondSeparator =
    packet.indexOf('|', firstSeparator + 1);

  int thirdSeparator =
    packet.indexOf('|', secondSeparator + 1);

  if (secondSeparator < 0 || thirdSeparator < 0) {

    Serial.println("Invalid voice packet.");

    return;
  }

  String target = packet.substring(
    firstSeparator + 1,
    secondSeparator
  );

  String messageId = packet.substring(
    secondSeparator + 1,
    thirdSeparator
  );

  String messageText = packet.substring(
    thirdSeparator + 1
  );

  if (target != HELMET_ID) {

    Serial.println(
      "Voice message intended for another helmet."
    );

    return;
  }

  if (!validMessageId(messageId) ||
      messageText.length() == 0 ||
      messageText.length() > 255) {

    Serial.println("Invalid voice message.");

    return;
  }

  // Prevent repeated playback of the latest message.

  if (messageId == lastVoiceId) {

    Serial.println(
      "Duplicate voice message ignored."
    );

    return;
  }

  if (voiceBusy) {

    Serial.println(
      "Speech busy. Message must be retried."
    );

    return;
  }

  if (!audioReady) {

    lastVoiceId = messageId;
    voiceStatus = "failed";

    return;
  }

  VoiceMessage message = {};

  messageId.toCharArray(
    message.id,
    sizeof(message.id)
  );

  messageText.toCharArray(
    message.text,
    sizeof(message.text)
  );

  if (xQueueSend(
        voiceQueue,
        &message,
        0
      ) != pdTRUE) {

    Serial.println("Voice queue unavailable.");

    return;
  }

  lastVoiceId = messageId;
  voiceStatus = "received";
  voiceBusy = true;

  Serial.println();
  Serial.println("[ SUPERVISOR MESSAGE RECEIVED ]");

  Serial.print("Target: ");
  Serial.println(target);

  Serial.print("Message ID: ");
  Serial.println(messageId);

  Serial.print("Message: ");
  Serial.println(messageText);
}

// ========== INITIALIZE LORA ==========

void initializeLoRa() {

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

  if (!LoRa.begin(LORA_FREQUENCY)) {

    Serial.println(
      "LoRa initialization FAILED!"
    );

    loraReady = false;

    return;
  }

  LoRa.setSignalBandwidth(125E3);
  LoRa.setSpreadingFactor(7);
  LoRa.setCodingRate4(5);
  LoRa.setSyncWord(0x12);

  loraReady = true;

  Serial.println("Helmet LoRa READY!");
}

// ========== CREATE SENSOR PACKET ==========

String createSensorPacket() {

  String message = "";

  message.reserve(255);

  message += "ID=";
  message += HELMET_ID;

  message += ",SEQ=";
  message += String(packetNumber);

  message += ",T=";
  message += String(temperature, 1);

  message += ",H=";
  message += String(humidity, 1);

  message += ",TA=";
  message += String(temperatureAlert ? 1 : 0);

  message += ",GA=";
  message += String(gasAnalog);

  message += ",GAL=";
  message += String(gasAlert ? 1 : 0);

  message += ",FAL=";
  message += String(flameAlert ? 1 : 0);

  message += ",W=";
  message += String(helmetWorn ? 1 : 0);

  message += ",AX=";
  message += String(ax, 2);

  message += ",AY=";
  message += String(ay, 2);

  message += ",AZ=";
  message += String(az, 2);

  message += ",GX=";
  message += String(gx, 2);

  message += ",GY=";
  message += String(gy, 2);

  message += ",GZ=";
  message += String(gz, 2);

  message += ",FALL=";
  message += String(fallDetected ? 1 : 0);

  message += ",SOS=";
  message += String(sosActive ? 1 : 0);

  message += ",HAZ=";
  message += String(hazardAlert ? 1 : 0);

  message += ",ALM=";
  message += String(
    (hazardAlert || sosActive) ? 1 : 0
  );

  // Voice acknowledgement.

  if (lastVoiceId.length() > 0) {

    message += ",VACK=";
    message += lastVoiceId;

    message += ",VSTATUS=";
    message += voiceStatus;
  }

  // Optional diagnostic fields.

  String diagnostics = "";

  diagnostics += ",FD=";
  diagnostics += String(flameDigital);

  diagnostics += ",FA=";
  diagnostics += String(flameAnalog);

  diagnostics += ",GD=";
  diagnostics += String(gasDigital);

  diagnostics += ",IR=";
  diagnostics += String(irState);

  diagnostics += ",ACC=";
  diagnostics += String(totalAcceleration, 2);

  if (message.length() + diagnostics.length() <= 255) {
    message += diagnostics;
  }

  return message;
}

// ========== POLL INCOMING LORA PACKETS ==========

void pollLoRaReceiver() {

  int packetSize = LoRa.parsePacket();

  if (packetSize <= 0) {
    return;
  }

  String receivedPacket = "";

  receivedPacket.reserve(255);

  while (LoRa.available()) {
    receivedPacket += (char)LoRa.read();
  }

  Serial.println();
  Serial.println("[ RAW LORA PACKET RECEIVED ]");

  Serial.print("Packet size: ");
  Serial.println(packetSize);

  Serial.print("RAW LORA RECEIVED: ");
  Serial.println(receivedPacket);

  Serial.print("RSSI: ");
  Serial.println(LoRa.packetRssi());

  Serial.print("SNR: ");
  Serial.println(LoRa.packetSnr());

  processVoicePacket(receivedPacket);

  // Resume polling-based reception.

  LoRa.parsePacket();
}

// ========== SEND SENSOR DATA ==========

void sendLoRaData() {

  if (!loraReady || radioState != RADIO_IDLE) {
    return;
  }

  String message = createSensorPacket();

  if (message.length() > 255) {

    Serial.println(
      "ERROR: LoRa packet too large."
    );

    return;
  }

  if (LoRa.beginPacket() == 0) {

    Serial.println("LoRa radio busy.");

    return;
  }

  LoRa.print(message);

  // Blocking transmission.
  // Compatible with installed LoRa library.

  if (LoRa.endPacket() != 1) {

    Serial.println("LoRa transmission failed.");

    LoRa.idle();

    return;
  }

  // Immediately start the receive window.

  receiveWindowStarted = millis();

  radioState = RADIO_RECEIVING;

  // Use polling mode consistently.

  pollLoRaReceiver();

  packetNumber++;

  Serial.println();

  Serial.print("LoRa packet transmitted: ");
  Serial.println(message);

  Serial.print("Packet bytes: ");
  Serial.println(message.length());

  Serial.println(
    "Listening for supervisor voice messages..."
  );
}

// ========== BIDIRECTIONAL LORA SERVICE ==========

void serviceLoRa() {

  if (!loraReady) {
    return;
  }

  unsigned long now = millis();

  // Receive voice packets after telemetry.

  if (radioState == RADIO_RECEIVING) {

    pollLoRaReceiver();

    if (millis() - receiveWindowStarted >=
        LORA_RX_WINDOW) {

      radioState = RADIO_IDLE;
    }

    return;
  }

  // Transmit approximately every 3 seconds.

  if ((int32_t)(now - nextTransmission) >= 0) {

    nextTransmission =
      now + LORA_TX_INTERVAL + random(0, 201);

    sendLoRaData();

  } else {

    // Continue listening even outside the
    // protected receive window.

    pollLoRaReceiver();
  }
}

// ========== MPU6050 FALL DETECTION ==========

// Estimate orientation change from gravity vectors during quiet periods.

float gravityAngle(float x1, float y1, float z1,
                   float x2, float y2, float z2) {

  float n1 = sqrt(x1*x1 + y1*y1 + z1*z1);
  float n2 = sqrt(x2*x2 + y2*y2 + z2*z2);

  if (n1 < 0.1f || n2 < 0.1f) return 0.0f;

  float c = (x1*x2 + y1*y2 + z1*z2)/(n1*n2);

  return acosf(constrain(c, -1.0f, 1.0f)) * 180.0f / PI;
}

void readMPU6050() {

  static unsigned long lastSample = 0;

  static bool baselineReady = false;
  static float bx = 0, by = 0, bz = 0;

  static bool candidate = false;

  static bool impact = false;
  static bool lowG = false;
  static bool rotation = false;

  static unsigned long eventStart = 0;
  static unsigned long stillStart = 0;

  static bool stillTracking = false;
  static bool wornTracking = false;

  static unsigned long wornStart = 0;

  unsigned long now = millis();

  fallDetected =
    fallEverDetected &&
    (now - lastFallTime < FALL_HOLD_TIME);

  if (now - lastSample < MOTION_INTERVAL) return;

  unsigned long sampleGap = now - lastSample;

  lastSample = now;

  sensors_event_t a, g, temp;

  mpu.getEvent(&a, &g, &temp);

  ax = a.acceleration.x;
  ay = a.acceleration.y;
  az = a.acceleration.z;

  gx = g.gyro.x;
  gy = g.gyro.y;
  gz = g.gyro.z;

  totalAcceleration = sqrt(ax*ax + ay*ay + az*az);

  float angularSpeed = sqrt(gx*gx + gy*gy + gz*gz);

  irState = digitalRead(IR_PIN);

  helmetWorn = (irState == LOW);

  if (!helmetWorn) {
    wornTracking = false;
  } else if (!wornTracking) {
    wornTracking = true;
    wornStart = now;
  }

  bool wornBeforeEvent =
    wornTracking && (now - wornStart >= 150);

  bool quiet =
    fabsf(totalAcceleration - 9.81f) < 1.5f &&
    angularSpeed < 0.35f;

  bool hit =
    totalAcceleration > FALL_THRESHOLD;

  bool low =
    totalAcceleration < FREE_FALL_THRESHOLD;

  bool fastRotation =
    angularSpeed > FALL_ROTATION_THRESHOLD;

  if (!candidate) {

    if (baselineReady &&
        wornBeforeEvent &&
        (hit || low || fastRotation)) {

      candidate = true;

      eventStart = now;

      impact = hit;
      lowG = low;
      rotation = fastRotation;

      stillTracking = false;

      Serial.println(
        "Possible fall: collecting evidence"
      );

    } else if (quiet && helmetWorn) {

      if (!baselineReady) {

        bx = ax;
        by = ay;
        bz = az;

        baselineReady = true;

      } else {

        bx = 0.95f*bx + 0.05f*ax;
        by = 0.95f*by + 0.05f*ay;
        bz = 0.95f*bz + 0.05f*az;
      }

    } else if (!helmetWorn) {

      baselineReady = false;
    }

    return;
  }

  unsigned long elapsed = now - eventStart;

  if (elapsed <= FALL_EVENT_WINDOW) {

    impact |= hit;
    lowG |= low;
    rotation |= fastRotation;
  }

  // A short impact alone is insufficient. Require a dynamic event,
  // changed resting orientation, and a quiet post-event interval.

  if (sampleGap > 50 || !quiet) {
    stillTracking = false;
  }

  if (quiet && !stillTracking) {

    stillTracking = true;
    stillStart = now;
  }

  float tilt = gravityAngle(
    bx, by, bz,
    ax, ay, az
  );

  if (elapsed >= 200 &&
      elapsed <= FALL_EVENT_WINDOW + FALL_SETTLE_WINDOW &&
      (impact || lowG) &&
      rotation &&
      quiet &&
      stillTracking &&
      now - stillStart >= FALL_STILL_TIME &&
      tilt >= FALL_TILT_THRESHOLD) {

    lastFallTime = now;

    fallEverDetected = true;
    fallDetected = true;

    candidate = false;
    baselineReady = false;

    Serial.println(
      "Suspected worker fall: combined evidence detected"
    );

  } else if (
    (elapsed > FALL_EVENT_WINDOW && !(impact || lowG)) ||
    elapsed > FALL_EVENT_WINDOW + FALL_SETTLE_WINDOW
  ) {

    candidate = false;
    baselineReady = false;

    Serial.println("Fall candidate rejected");
  }
}

// ========== SERIAL MONITOR OUTPUT ==========

void printAllReadings() {

  Serial.println();
  Serial.println("==================================");
  Serial.println("     SMART SAFETY HELMET DATA");
  Serial.println("==================================");

  Serial.print("Helmet ID: ");
  Serial.println(HELMET_ID);

  // DHT22

  Serial.println();
  Serial.println("[ DHT22 SENSOR ]");

  Serial.print("Temperature: ");
  Serial.print(temperature);
  Serial.println(" C");

  Serial.print("Humidity: ");
  Serial.print(humidity);
  Serial.println(" %");

  Serial.print("Temperature Alert: ");
  Serial.println(
    temperatureAlert ? "YES" : "NO"
  );

  // Flame sensor

  Serial.println();
  Serial.println("[ FLAME SENSOR ]");

  Serial.print("Flame DO: ");
  Serial.println(flameDigital);

  Serial.print("Flame AO: ");
  Serial.println(flameAnalog);

  Serial.print("Flame Alert: ");
  Serial.println(flameAlert ? "YES" : "NO");

  // MQ-4 sensor

  Serial.println();
  Serial.println("[ MQ-4 GAS SENSOR ]");

  Serial.print("MQ-4 DO: ");
  Serial.println(gasDigital);

  Serial.print("MQ-4 AO: ");
  Serial.println(gasAnalog);

  Serial.print("Gas Alert: ");
  Serial.println(gasAlert ? "YES" : "NO");

  // IR sensor

  Serial.println();
  Serial.println("[ IR HELMET SENSOR ]");

  Serial.print("IR Raw State: ");
  Serial.println(irState);

  Serial.print("Helmet Worn: ");
  Serial.println(helmetWorn ? "YES" : "NO");

  // MPU6050

  Serial.println();
  Serial.println("[ MPU6050 MOTION SENSOR ]");

  Serial.print("Accel X: ");
  Serial.println(ax);

  Serial.print("Accel Y: ");
  Serial.println(ay);

  Serial.print("Accel Z: ");
  Serial.println(az);

  Serial.print("Total Acceleration: ");
  Serial.println(totalAcceleration);

  Serial.print("Gyro X: ");
  Serial.println(gx);

  Serial.print("Gyro Y: ");
  Serial.println(gy);

  Serial.print("Gyro Z: ");
  Serial.println(gz);

  Serial.print("Fall Alert: ");
  Serial.println(fallDetected ? "YES" : "NO");

  // MPU6050 diagnostic.

  if (ax == 0.0 && ay == 0.0 && az == 0.0) {

    Serial.println(
      "WARNING: Abnormal zero acceleration readings."
    );
  }

  // SOS button

  Serial.println();
  Serial.println("[ SOS BUTTON ]");

  Serial.print("SOS Status: ");
  Serial.println(
    sosActive ? "ACTIVE" : "INACTIVE"
  );

  // Overall status

  Serial.println();
  Serial.println("[ OVERALL SYSTEM STATUS ]");

  Serial.print("Hazard: ");
  Serial.println(
    hazardAlert ? "DETECTED" : "NONE"
  );

  Serial.print("Alarm Active: ");
  Serial.println(
    (hazardAlert || sosActive) ? "YES" : "NO"
  );

  // Voice communication

  Serial.println();
  Serial.println("[ VOICE COMMUNICATION ]");

  Serial.print("TTS Ready: ");
  Serial.println(audioReady ? "YES" : "NO");

  Serial.print("Speaking: ");
  Serial.println(voiceBusy ? "YES" : "NO");

  Serial.print("Last Message ID: ");

  Serial.println(
    lastVoiceId.length() > 0
      ? lastVoiceId
      : "None"
  );

  Serial.print("Voice Status: ");

  Serial.println(
    voiceStatus.length() > 0
      ? voiceStatus
      : "Waiting"
  );

  Serial.println("==================================");
}

// ========== READ OTHER SENSORS ==========

void readSensors() {

  unsigned long now = millis();

  if (now - lastSensorRead < SENSOR_INTERVAL) {
    return;
  }

  lastSensorRead = now;

  // DHT22

  float newTemperature = dht.readTemperature();

  float newHumidity = dht.readHumidity();

  if (!isnan(newTemperature) &&
      !isnan(newHumidity)) {

    temperature = newTemperature;

    humidity = newHumidity;

    temperatureAlert =
      temperature > TEMP_THRESHOLD;

  } else {

    Serial.println(
      "WARNING: DHT22 reading failed!"
    );
  }

  // Flame sensor

  flameDigital = digitalRead(FLAME_DO_PIN);

  flameAnalog = analogRead(FLAME_AO_PIN);

  flameAlert = (flameDigital == HIGH);

  // MQ-4 gas sensor

  gasDigital = digitalRead(MQ4_DO_PIN);

  gasAnalog = analogRead(MQ4_AO_PIN);

  gasAlert = false;

  // IR helmet wearing sensor

  irState = digitalRead(IR_PIN);

  helmetWorn = (irState == LOW);

  // Combined hazard

  hazardAlert =
    temperatureAlert ||
    flameAlert ||
    gasAlert ||
    fallDetected;

  printAllReadings();
}

// ========== SOS BUTTON ==========

void checkSOSButton() {

  bool reading = digitalRead(SOS_BUTTON_PIN);

  unsigned long now = millis();

  if (reading != lastButtonReading) {

    lastDebounceTime = now;
  }

  if (now - lastDebounceTime >= DEBOUNCE_DELAY) {

    if (reading != stableButtonState) {

      stableButtonState = reading;

      if (stableButtonState == LOW) {

        sosActive = !sosActive;

        if (sosActive) {

          Serial.println(
            "!!! SOS ACTIVATED !!!"
          );

        } else {

          Serial.println("SOS CANCELLED");
        }
      }
    }
  }

  lastButtonReading = reading;
}

// ========== LED AND BUZZER ==========

void updateAlarm() {

  unsigned long now = millis();

  hazardAlert =
    temperatureAlert ||
    flameAlert ||
    gasAlert ||
    fallDetected;

  int alarmMode = 0;

  if (sosActive) {

    alarmMode = 2;

  } else if (hazardAlert) {

    alarmMode = 1;
  }

  if (alarmMode != previousAlarmMode) {

    beepStartTime = now;

    previousAlarmMode = alarmMode;
  }

  alarmActive = (alarmMode != 0);

  digitalWrite(
    LED_PIN,
    alarmActive ? HIGH : LOW
  );

  if (alarmMode == 0) {

    setBuzzer(false);

    return;
  }

  unsigned long elapsed = now - beepStartTime;

  if (alarmMode == 2) {

    bool buzzerOn =
      (elapsed % (2UL * SOS_BEEP_INTERVAL))
      < SOS_BEEP_INTERVAL;

    setBuzzer(buzzerOn);

  } else {

    bool buzzerOn =
      (elapsed % (2UL * HAZARD_BEEP_INTERVAL))
      < HAZARD_BEEP_INTERVAL;

    setBuzzer(buzzerOn);
  }
}

// ========== SETUP ==========

void setup() {

  Serial.begin(115200);

  delay(1000);

  Serial.println();
  Serial.println("==================================");
  Serial.println(" NEXBYTE SMART SAFETY HELMET");
  Serial.println(" SENSOR + LORA + OFFLINE TTS");
  Serial.println(" UPDATED LORA RECEIVER");
  Serial.println("==================================");

  Serial.print("Helmet ID: ");
  Serial.println(HELMET_ID);

  // Sensor pins

  pinMode(FLAME_DO_PIN, INPUT);
  pinMode(FLAME_AO_PIN, INPUT);

  pinMode(MQ4_DO_PIN, INPUT);
  pinMode(MQ4_AO_PIN, INPUT);

  pinMode(SOS_BUTTON_PIN, INPUT_PULLUP);

  pinMode(IR_PIN, INPUT);

  pinMode(LED_PIN, OUTPUT);
  pinMode(BUZZER_PIN, OUTPUT);

  digitalWrite(LED_PIN, LOW);

  setBuzzer(false);

  // DHT22

  dht.begin();

  // MPU6050

  Wire.begin(
    MPU_SDA_PIN,
    MPU_SCL_PIN
  );

  if (!mpu.begin()) {

    Serial.println(
      "MPU6050 not detected!"
    );

    while (true) {

      digitalWrite(LED_PIN, LOW);

      setBuzzer(false);

      delay(10);
    }
  }

  mpu.setAccelerometerRange(
    MPU6050_RANGE_8_G
  );

  mpu.setGyroRange(
    MPU6050_RANGE_500_DEG
  );

  mpu.setFilterBandwidth(
    MPU6050_BAND_21_HZ
  );

  Serial.println("MPU6050 initialized.");

  // Initialize LoRa.

  initializeLoRa();

  // Initialize TTS.

  initializeAudio();

  // Transmission timing.

  randomSeed(esp_random());

  nextTransmission =
    millis() + LORA_TX_INTERVAL + random(0, 201);

  Serial.println();
  Serial.println("==================================");
  Serial.println(" HELMET SYSTEM INITIALIZED");
  Serial.println(" WAITING FOR SUPERVISOR MESSAGES");
  Serial.println("==================================");
}

// ========== MAIN LOOP ==========

void loop() {

  // Prioritize radio polling.

  serviceLoRa();

  checkSOSButton();

  readMPU6050();

  updateAlarm();

  checkSpeechResult();

  serviceLoRa();

  readSensors();

  serviceLoRa();

  delay(1);
}
