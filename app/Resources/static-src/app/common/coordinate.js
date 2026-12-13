import {encryptToBase64} from '../../libs/xxtea';

class DeviceIdManager {
  constructor() {
    this._VERSION = '1';
    this._CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    this._STORAGE_KEY = 'device_id_trace';
  }

  /**
   * 获取设备 ID (优先从本地获取，不存在或非法则生成)
   */
  get() {
    let id = null;
    try {
      id = localStorage.getItem(this._STORAGE_KEY);
    } catch (e) {}

    if (id && this.validate(id)) {
      return id;
    }

    const newId = this.generate();
    try {
      localStorage.setItem(this._STORAGE_KEY, newId);
    } catch (e) {}
    return newId;
  }

  /**
   * 生成 20 位 ID
   */
  generate() {
    const datePart = this._getDatePartRaw();    // 6位 (YYMMDD)
    const randomPart = this._getRandomPart(10); // 10位
    const idPrefix = this._VERSION + datePart + randomPart; // 17位

    return idPrefix + this._calculateChecksum(idPrefix);    // 3位
  }

  /**
   * 校验合法性
   */
  validate(id) {
    if (!id || id.length !== 20 || id.charAt(0) !== this._VERSION) return false;
    return this._calculateChecksum(id.substring(0, 17)) === id.substring(17, 20);
  }

  // --- 内部逻辑 ---

  /**
   * 获取原样日期 YYMMDD
   */
  _getDatePartRaw() {
    const now = new Date();
    const yy = String(now.getFullYear()).slice(-2);
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');
    return yy + mm + dd;
  }

  /**
   * 生成指定长度随机字符串
   */
  _getRandomPart(len) {
    let res = '';
    for (let i = 0; i < len; i++) {
      res += this._CHARS[Math.floor(Math.random() * 62)];
    }
    return res;
  }

  /**
   * 核心校验算法
   */
  _calculateChecksum(payload) {
    let s1 = 0, s2 = 0, s3 = 0;
    const n = this._CHARS.length;

    for (let i = 0; i < payload.length; i++) {
      const charIndex = this._CHARS.indexOf(payload[i]);
      // 如果字符不在 CHARS 中（如日期部分的数字），使用其 ASCII 码
      const val = charIndex === -1 ? payload.charCodeAt(i) : charIndex;
      const weight = i + 1;

      s1 = (s1 + val * weight) % n;
      s2 = (s2 ^ (val + weight)) % n;
      s3 = (s3 + s1 + s2) % n;
    }

    return this._CHARS[s1] + this._CHARS[s2] + this._CHARS[s3];
  }
}

const deviceManager = new DeviceIdManager();

export default class Coordinate {
  getCoordinate(event, secret) {
    const point = Math.round(event.screenX) + ',' + Math.round(event.screenY);
    const encryptedPoint = encryptToBase64(point, 'x7t0B51WzIuP');
    return `1.${deviceManager.get()}.${encryptedPoint}`;
  }
}
