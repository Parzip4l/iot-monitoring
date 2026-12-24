/**
 * Subscriber khusus penimbangan depo (topic sensor/weight).
 * Berjalan terpisah dari subscriber.js supaya tidak mengganggu data sensor operasional.
 *
 * Memakai node_modules milik subscriber utama (default /var/www/broker):
 *   pm2 start deploy/subscriber/weight-subscriber.cjs --name weight-subscriber --interpreter node
 */
const { createRequire } = require('module');
const load = createRequire(`${process.env.SUBSCRIBER_DIR || '/var/www/broker'}/subscriber.js`);

load('dotenv').config({ path: process.env.SUBSCRIBER_ENV || '/etc/iot-broker/subscriber.env', quiet: true });
const mqtt = load('mqtt');
const axios = load('axios');

const BROKER_URL = process.env.WEIGHT_BROKER_URL || 'mqtt://127.0.0.1:1883';
const TOPIC = process.env.WEIGHT_TOPIC || 'sensor/weight';
const API = `${(process.env.LARAVEL_API_BASE_URL || 'http://127.0.0.1').replace(/\/$/, '')}/api/weight/store`;
const RETRY_MS = Number(process.env.WEIGHT_RETRY_MS) || 10000;
const MAX_QUEUE = 1000;

const queue = [];
let sending = false;

// Pengukuran jarang terjadi, jadi pesan disimpan di antrean sampai Laravel menerimanya.
async function flush() {
    if (sending) return;
    sending = true;
    while (queue.length) {
        try {
            const res = await axios.post(API, { payload: queue[0] }, {
                timeout: 10000,
                headers: { Accept: 'application/json', ...(process.env.INGEST_API_KEY && { 'X-API-Key': process.env.INGEST_API_KEY }) },
            });
            console.log(res.data.duplicate ? '↩️ Sudah tersimpan sebelumnya' : `✅ Tersimpan (id ${res.data.id})`);
            queue.shift();
        } catch (err) {
            const status = err.response?.status;
            console.error(`❌ Gagal mengirim (HTTP ${status || 'network'}):`, err.response?.data?.error || err.message);
            if (status === 422) {
                queue.shift(); // Isi pesan salah, dikirim ulang pun tetap ditolak.
                continue;
            }
            setTimeout(flush, RETRY_MS);
            break;
        }
    }
    sending = false;
}

const client = mqtt.connect(BROKER_URL, {
    username: process.env.MQTT_USERNAME,
    password: process.env.MQTT_PASSWORD,
    reconnectPeriod: 5000,
});

client.on('connect', () => client.subscribe(TOPIC, { qos: 1 }, (err, granted) => {
    if (err || granted?.some(g => g.qos === 128)) console.error(`❌ Gagal subscribe ${TOPIC}`, err?.message || 'ditolak broker');
    else console.log(`📡 Terhubung, menunggu data di ${TOPIC}`);
}));
client.on('message', (_topic, message) => {
    if (queue.length >= MAX_QUEUE) queue.shift();
    queue.push(message.toString());
    console.log(`📥 ${queue[queue.length - 1]}`);
    flush();
});
client.on('error', err => console.error('❌ MQTT:', err.message));
client.on('close', () => console.log('⚠️ Koneksi broker terputus'));
