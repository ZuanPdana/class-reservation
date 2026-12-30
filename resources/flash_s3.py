import json
import subprocess
import sys
import time
from pathlib import Path

from serial import Serial
from serial.tools import list_ports


def configure(port, action):
    with Serial(port=None, baudrate=115200, timeout=0.5, write_timeout=3) as link:
        link.dtr = link.rts = False
        link.port = port
        link.open()
        deadline = time.monotonic() + 19
        while time.monotonic() < deadline:
            link.write(b"\nS3:HELLO\n")
            if link.readline().strip() == b"S3:READY 1":
                break
        else:
            return 12

        if action == "save":
            data = sys.stdin.buffer.read(3072)
            if len(data) > 3060 or not json.loads(data).get("device_id"):
                return 3
            link.write(b"S3:SAVE " + data + b"\n")
        else:
            link.write(b"S3:SCAN\n")
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            reply = link.readline(16384).strip()
            if action == "save" and reply == b"S3:SAVED":
                return 0
            if action == "scan" and reply.startswith(b"S3:WIFI "):
                networks = json.loads(reply[8:])
                if not isinstance(networks, list):
                    return 13
                print(json.dumps(list(dict.fromkeys(n["ssid"] for n in networks if n["ssid"]))))
                return 0
        return 13


def main():
    ports = {port.device: port.description for port in list_ports.comports() if port.vid is not None}
    if sys.argv[1] == "ports":
        print(json.dumps(ports))
        return 0

    port = sys.argv[2]
    if port not in ports:
        return 2
    if sys.argv[1] in ("save", "scan"):
        return configure(port, sys.argv[1])

    packages = Path.home() / ".platformio/packages"
    tool = packages / "tool-esptoolpy/esptool.py"
    boot = packages / "framework-arduinoespressif32/tools/partitions/boot_app0.bin"
    project = Path(sys.argv[1])
    images = ("bootloader.bin", "partitions.bin", "firmware.bin")
    build = next((folder for folder in (project / ".pio/build/web-s3", project / "web-release")
                  if all((folder / name).is_file() for name in images)), None)
    if build is None or not tool.is_file() or not boot.is_file():
        return 10
    base = [sys.executable, str(tool), "--chip", "esp32s3", "--port", port]
    probe = subprocess.run(
        [*base, "--no-stub", "--after", "no_reset", "flash_id"],
        stdin=subprocess.DEVNULL, capture_output=True, timeout=20,
    )
    if probe.returncode or b"Detected flash size: 16MB" not in probe.stdout:
        return 11
    command = [
        *base, "--before", "no_reset",
        "--baud", "460800", "--after", "hard_reset", "write_flash",
        "--flash_size", "16MB", "0x0", str(build / "bootloader.bin"),
        "0x8000", str(build / "partitions.bin"), "0xe000", str(boot),
        "0x10000", str(build / "firmware.bin"),
    ]
    return subprocess.run(command, timeout=125, stdin=subprocess.DEVNULL).returncode


if __name__ == "__main__":
    sys.exit(main())
