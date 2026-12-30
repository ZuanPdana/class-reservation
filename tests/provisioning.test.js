import test from 'node:test';
import assert from 'node:assert/strict';
import provisioning from '../resources/js/provisioning.js';

test('browser scans and provisions over USB without sending Wi-Fi data to the web server', async () => {
    let stream, saved;
    const settings = { device_id: 'ESP-1', username: 'device-ESP-1', client_id: 'device-ESP-1',
        room_id: 5, revision: 3, host: 'broker.example.org', port: 8883, mqtt_password: 'mqtt-secret' };
    const replies = {
        HELLO: 'READY 2', SCAN: 'WIFI [{"ssid":"Kelas","rssi":-45}]',
        SAVE: 'SAVED', RESTART: 'RESTARTING', RESET: 'RESET_OK',
    };
    const port = {
        async open() {
            this.readable = new ReadableStream({ start(controller) { stream = controller; } });
            this.writable = new WritableStream({
                write(data) {
                    const line = new TextDecoder().decode(data).trim().slice(3);
                    const cmd = line.split(' ')[0];
                    if (cmd === 'SAVE') saved = JSON.parse(line.slice(5));
                    stream.enqueue(new TextEncoder().encode('S3:'));
                    stream.enqueue(new TextEncoder().encode(replies[cmd] + '\r\n'));
                },
            });
        },
        async close() { this.readable = this.writable = null; },
    };
    globalThis.window = { isSecureContext: true, addEventListener() {} };
    globalThis.document = { querySelector: () => ({ content: 'csrf' }) };
    globalThis.confirm = () => true;
    navigator.serial = { requestPort: async () => port, addEventListener() {} };
    globalThis.fetch = async (url, options) => {
        assert.equal(options.body, undefined);
        if (url === '/status') {
            assert.equal(options.headers['X-Provisioning-Id'], saved.provisioning);
            return Response.json({ online: true });
        }
        return Response.json(settings);
    };
    const panel = provisioning();
    panel.$root = { dataset: { settings: '/config', status: '/status', revision: '3', room: '5', host: settings.host, port: '8883' } };
    panel.$nextTick = () => {};
    panel.init();
    await panel.run('connect');
    await panel.run('scan');
    assert.equal(panel.networks[0].ssid, 'Kelas');
    panel.ssid = 'Kelas';
    panel.wifi = 'wifi-secret';
    await panel.run('save');
    assert.equal(saved.wifi_password, 'wifi-secret');
    assert.equal(saved.mqtt_password, 'mqtt-secret');
    assert.equal(panel.wifi, '');
    await new Promise(resolve => setTimeout(resolve, 4200));
    assert.equal(panel.status, 'Online');
    panel.receive('Gagal tersambung. MQTT=-10, CONNACK=4');
    assert.equal(panel.status, 'Failed');
    assert.match(panel.authError, /CONNACK 4/);
    panel.manualMqtt = true;
    panel.username = 'device-A304';
    panel.manualPassword = ' manual-secret! ';
    panel.wifi = 'wifi-secret';
    await panel.run('save');
    assert.equal(saved.username, 'device-A304');
    assert.equal(saved.client_id, settings.client_id);
    assert.equal(saved.mqtt_password, ' manual-secret! ');
    assert.equal(panel.manualPassword, '');
    assert.equal(panel.authError, '');
    await panel.run('restart');
    await panel.run('reset');
    assert.equal(panel.ssid, '');
    assert.doesNotMatch(panel.logs.join(' '), /secret/);
    await panel.run('disconnect');
    assert.equal(panel.status, 'Disconnected');
});
