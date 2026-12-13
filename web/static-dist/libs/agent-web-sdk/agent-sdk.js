(function(){"use strict";try{if(typeof document<"u"){var e=document.createElement("style");e.appendChild(document.createTextNode(".agent-sdk-floating-button{position:fixed;z-index:2000;width:50px;height:50px;border-radius:50%;touch-action:none;-webkit-user-select:none;user-select:none;opacity:60%;box-shadow:0 2.7px 18px #32b2ff1a,0 1.8px 9px #32b2ff66}.agent-sdk-floating-button:hover{cursor:pointer}.agent-sdk-floating-button img{display:block;width:100%;height:100%;border-radius:50%;object-fit:cover;object-position:center}.agent-sdk-floating-button img:hover{cursor:pointer}.agent-sdk-unread-count{display:none;position:absolute;z-index:2000;right:0;top:0;background-color:#ff4d4f;padding:0 6px;border-radius:999px;font-size:12px;line-height:16px;color:#fff;font-weight:500}.agent-sdk-unread-count:hover{cursor:pointer}.agent-sdk-floating-iframe{display:none;position:fixed;border:none}.agent-sdk-floating-reminder{position:fixed;z-index:2000;width:fit-content;height:fit-content;bottom:20px;right:90px;border-radius:20px 20px 0;border:1px solid #CEB2FF;background:linear-gradient(137deg,#fbf7ff 3.4%,#f7f9ff 35.69%,#f7fcff 97.01%);box-shadow:0 4px 12px #32b2ff0d,0 4px 10px #32b2ff0d,0 4px 12px #00588e0d;padding:16px 20px;display:none;flex-direction:column}.agent-sdk-floating-reminder .title-container{width:100%;display:flex;flex-direction:row;justify-content:space-between;align-items:center}.agent-sdk-floating-reminder .title-container .title,.agent-sdk-floating-reminder .content{display:none}.agent-sdk-floating-reminder .title-container .title{font-size:16px;font-style:normal;font-weight:500;line-height:24px;background:linear-gradient(116deg,#9832ff 16.39%,#323cff 45.17%,#32adff 83.33%);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent}.agent-sdk-floating-reminder .title-container svg{cursor:pointer}.agent-sdk-floating-reminder .content{color:#37393d;font-size:14px;font-style:normal;font-weight:400;line-height:24px}.agent-sdk-floating-reminder button{display:none;border:none;width:fit-content;padding:4px 15px;border-radius:999px;background:linear-gradient(137deg,#9832ff 3.4%,#323cff 35.69%,#32c8ff 97.01%);color:#fff;font-size:14px;font-style:normal;font-weight:500;line-height:22px;cursor:pointer}")),document.head.appendChild(e)}}catch(t){console.error("vite-plugin-css-injected-by-js",t)}})();
function Ae(u) {
  return Ae = typeof Symbol == "function" && typeof Symbol.iterator == "symbol" ? function(r) {
    return typeof r;
  } : function(r) {
    return r && typeof Symbol == "function" && r.constructor === Symbol && r !== Symbol.prototype ? "symbol" : typeof r;
  }, Ae(u);
}
function mr(u, r) {
  if (!(u instanceof r)) throw new TypeError("Cannot call a class as a function");
}
function Wi(u) {
  var r = function(o, a) {
    if (Ae(o) != "object" || !o) return o;
    var d = o[Symbol.toPrimitive];
    if (d !== void 0) {
      var y = d.call(o, a);
      if (Ae(y) != "object") return y;
      throw new TypeError("@@toPrimitive must return a primitive value.");
    }
    return String(o);
  }(u, "string");
  return Ae(r) == "symbol" ? r : String(r);
}
function Ki(u, r) {
  for (var o = 0; o < r.length; o++) {
    var a = r[o];
    a.enumerable = a.enumerable || !1, a.configurable = !0, "value" in a && (a.writable = !0), Object.defineProperty(u, Wi(a.key), a);
  }
}
function yr(u, r, o) {
  return r && Ki(u.prototype, r), Object.defineProperty(u, "prototype", { writable: !1 }), u;
}
var Zi = function() {
  function u() {
    mr(this, u), this._listeners = {};
  }
  return yr(u, [{ key: "on", value: function(r, o) {
    var a = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : 0;
    this._listeners[r] || (this._listeners[r] = []), o._priority = parseInt(a) || 0, this._listeners[r].indexOf(o) === -1 && (this._listeners[r].push(o), this._listeners[r].length > 1 && this._listeners[r].sort(this.listenerSorter));
  } }, { key: "listenerSorter", value: function(r, o) {
    return r._priority - o._priority;
  } }, { key: "off", value: function(r, o) {
    if (this._listeners[r] !== void 0) if (o !== void 0) {
      var a = this._listeners[r].indexOf(o);
      -1 < a && this._listeners[r].splice(a, 1);
    } else delete this._listeners[r];
  } }, { key: "trigger", value: function(r) {
    var o = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {};
    if (typeof r == "string" && (r = { type: r, data: Ae(o) === "object" && o !== null ? o : {} }), this._listeners[r.type] !== void 0) for (var a = this._listeners[r.type].length - 1; a >= 0; a--) this._listeners[r.type][a](r);
  } }, { key: "destroy", value: function() {
    this._listeners = {};
  } }]), u;
}();
function en() {
  /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/facebook/regenerator/blob/main/LICENSE */
  en = function() {
    return r;
  };
  var u, r = {}, o = Object.prototype, a = o.hasOwnProperty, d = Object.defineProperty || function(x, k, I) {
    x[k] = I.value;
  }, y = typeof Symbol == "function" ? Symbol : {}, w = y.iterator || "@@iterator", P = y.asyncIterator || "@@asyncIterator", F = y.toStringTag || "@@toStringTag";
  function q(x, k, I) {
    return Object.defineProperty(x, k, { value: I, enumerable: !0, configurable: !0, writable: !0 }), x[k];
  }
  try {
    q({}, "");
  } catch {
    q = function(k, I, Y) {
      return k[I] = Y;
    };
  }
  function J(x, k, I, Y) {
    var D = k && k.prototype instanceof de ? k : de, Q = Object.create(D.prototype), te = new ee(Y || []);
    return d(Q, "_invoke", { value: G(x, I, te) }), Q;
  }
  function H(x, k, I) {
    try {
      return { type: "normal", arg: x.call(k, I) };
    } catch (Y) {
      return { type: "throw", arg: Y };
    }
  }
  r.wrap = J;
  var _ = "suspendedStart", ne = "suspendedYield", re = "executing", ie = "completed", X = {};
  function de() {
  }
  function pe() {
  }
  function ge() {
  }
  var S = {};
  q(S, w, function() {
    return this;
  });
  var T = Object.getPrototypeOf, M = T && T(T(ue([])));
  M && M !== o && a.call(M, w) && (S = M);
  var v = ge.prototype = de.prototype = Object.create(S);
  function N(x) {
    ["next", "throw", "return"].forEach(function(k) {
      q(x, k, function(I) {
        return this._invoke(k, I);
      });
    });
  }
  function Z(x, k) {
    function I(D, Q, te, ce) {
      var le = H(x[D], x, Q);
      if (le.type !== "throw") {
        var Ee = le.arg, Oe = Ee.value;
        return Oe && Ae(Oe) == "object" && a.call(Oe, "__await") ? k.resolve(Oe.__await).then(function(ke) {
          I("next", ke, te, ce);
        }, function(ke) {
          I("throw", ke, te, ce);
        }) : k.resolve(Oe).then(function(ke) {
          Ee.value = ke, te(Ee);
        }, function(ke) {
          return I("throw", ke, te, ce);
        });
      }
      ce(le.arg);
    }
    var Y;
    d(this, "_invoke", { value: function(D, Q) {
      function te() {
        return new k(function(ce, le) {
          I(D, Q, ce, le);
        });
      }
      return Y = Y ? Y.then(te, te) : te();
    } });
  }
  function G(x, k, I) {
    var Y = _;
    return function(D, Q) {
      if (Y === re) throw new Error("Generator is already running");
      if (Y === ie) {
        if (D === "throw") throw Q;
        return { value: u, done: !0 };
      }
      for (I.method = D, I.arg = Q; ; ) {
        var te = I.delegate;
        if (te) {
          var ce = ae(te, I);
          if (ce) {
            if (ce === X) continue;
            return ce;
          }
        }
        if (I.method === "next") I.sent = I._sent = I.arg;
        else if (I.method === "throw") {
          if (Y === _) throw Y = ie, I.arg;
          I.dispatchException(I.arg);
        } else I.method === "return" && I.abrupt("return", I.arg);
        Y = re;
        var le = H(x, k, I);
        if (le.type === "normal") {
          if (Y = I.done ? ie : ne, le.arg === X) continue;
          return { value: le.arg, done: I.done };
        }
        le.type === "throw" && (Y = ie, I.method = "throw", I.arg = le.arg);
      }
    };
  }
  function ae(x, k) {
    var I = k.method, Y = x.iterator[I];
    if (Y === u) return k.delegate = null, I === "throw" && x.iterator.return && (k.method = "return", k.arg = u, ae(x, k), k.method === "throw") || I !== "return" && (k.method = "throw", k.arg = new TypeError("The iterator does not provide a '" + I + "' method")), X;
    var D = H(Y, x.iterator, k.arg);
    if (D.type === "throw") return k.method = "throw", k.arg = D.arg, k.delegate = null, X;
    var Q = D.arg;
    return Q ? Q.done ? (k[x.resultName] = Q.value, k.next = x.nextLoc, k.method !== "return" && (k.method = "next", k.arg = u), k.delegate = null, X) : Q : (k.method = "throw", k.arg = new TypeError("iterator result is not an object"), k.delegate = null, X);
  }
  function oe(x) {
    var k = { tryLoc: x[0] };
    1 in x && (k.catchLoc = x[1]), 2 in x && (k.finallyLoc = x[2], k.afterLoc = x[3]), this.tryEntries.push(k);
  }
  function ve(x) {
    var k = x.completion || {};
    k.type = "normal", delete k.arg, x.completion = k;
  }
  function ee(x) {
    this.tryEntries = [{ tryLoc: "root" }], x.forEach(oe, this), this.reset(!0);
  }
  function ue(x) {
    if (x || x === "") {
      var k = x[w];
      if (k) return k.call(x);
      if (typeof x.next == "function") return x;
      if (!isNaN(x.length)) {
        var I = -1, Y = function D() {
          for (; ++I < x.length; ) if (a.call(x, I)) return D.value = x[I], D.done = !1, D;
          return D.value = u, D.done = !0, D;
        };
        return Y.next = Y;
      }
    }
    throw new TypeError(Ae(x) + " is not iterable");
  }
  return pe.prototype = ge, d(v, "constructor", { value: ge, configurable: !0 }), d(ge, "constructor", { value: pe, configurable: !0 }), pe.displayName = q(ge, F, "GeneratorFunction"), r.isGeneratorFunction = function(x) {
    var k = typeof x == "function" && x.constructor;
    return !!k && (k === pe || (k.displayName || k.name) === "GeneratorFunction");
  }, r.mark = function(x) {
    return Object.setPrototypeOf ? Object.setPrototypeOf(x, ge) : (x.__proto__ = ge, q(x, F, "GeneratorFunction")), x.prototype = Object.create(v), x;
  }, r.awrap = function(x) {
    return { __await: x };
  }, N(Z.prototype), q(Z.prototype, P, function() {
    return this;
  }), r.AsyncIterator = Z, r.async = function(x, k, I, Y, D) {
    D === void 0 && (D = Promise);
    var Q = new Z(J(x, k, I, Y), D);
    return r.isGeneratorFunction(k) ? Q : Q.next().then(function(te) {
      return te.done ? te.value : Q.next();
    });
  }, N(v), q(v, F, "Generator"), q(v, w, function() {
    return this;
  }), q(v, "toString", function() {
    return "[object Generator]";
  }), r.keys = function(x) {
    var k = Object(x), I = [];
    for (var Y in k) I.push(Y);
    return I.reverse(), function D() {
      for (; I.length; ) {
        var Q = I.pop();
        if (Q in k) return D.value = Q, D.done = !1, D;
      }
      return D.done = !0, D;
    };
  }, r.values = ue, ee.prototype = { constructor: ee, reset: function(x) {
    if (this.prev = 0, this.next = 0, this.sent = this._sent = u, this.done = !1, this.delegate = null, this.method = "next", this.arg = u, this.tryEntries.forEach(ve), !x) for (var k in this) k.charAt(0) === "t" && a.call(this, k) && !isNaN(+k.slice(1)) && (this[k] = u);
  }, stop: function() {
    this.done = !0;
    var x = this.tryEntries[0].completion;
    if (x.type === "throw") throw x.arg;
    return this.rval;
  }, dispatchException: function(x) {
    if (this.done) throw x;
    var k = this;
    function I(le, Ee) {
      return Q.type = "throw", Q.arg = x, k.next = le, Ee && (k.method = "next", k.arg = u), !!Ee;
    }
    for (var Y = this.tryEntries.length - 1; Y >= 0; --Y) {
      var D = this.tryEntries[Y], Q = D.completion;
      if (D.tryLoc === "root") return I("end");
      if (D.tryLoc <= this.prev) {
        var te = a.call(D, "catchLoc"), ce = a.call(D, "finallyLoc");
        if (te && ce) {
          if (this.prev < D.catchLoc) return I(D.catchLoc, !0);
          if (this.prev < D.finallyLoc) return I(D.finallyLoc);
        } else if (te) {
          if (this.prev < D.catchLoc) return I(D.catchLoc, !0);
        } else {
          if (!ce) throw new Error("try statement without catch or finally");
          if (this.prev < D.finallyLoc) return I(D.finallyLoc);
        }
      }
    }
  }, abrupt: function(x, k) {
    for (var I = this.tryEntries.length - 1; I >= 0; --I) {
      var Y = this.tryEntries[I];
      if (Y.tryLoc <= this.prev && a.call(Y, "finallyLoc") && this.prev < Y.finallyLoc) {
        var D = Y;
        break;
      }
    }
    D && (x === "break" || x === "continue") && D.tryLoc <= k && k <= D.finallyLoc && (D = null);
    var Q = D ? D.completion : {};
    return Q.type = x, Q.arg = k, D ? (this.method = "next", this.next = D.finallyLoc, X) : this.complete(Q);
  }, complete: function(x, k) {
    if (x.type === "throw") throw x.arg;
    return x.type === "break" || x.type === "continue" ? this.next = x.arg : x.type === "return" ? (this.rval = this.arg = x.arg, this.method = "return", this.next = "end") : x.type === "normal" && k && (this.next = k), X;
  }, finish: function(x) {
    for (var k = this.tryEntries.length - 1; k >= 0; --k) {
      var I = this.tryEntries[k];
      if (I.finallyLoc === x) return this.complete(I.completion, I.afterLoc), ve(I), X;
    }
  }, catch: function(x) {
    for (var k = this.tryEntries.length - 1; k >= 0; --k) {
      var I = this.tryEntries[k];
      if (I.tryLoc === x) {
        var Y = I.completion;
        if (Y.type === "throw") {
          var D = Y.arg;
          ve(I);
        }
        return D;
      }
    }
    throw new Error("illegal catch attempt");
  }, delegateYield: function(x, k, I) {
    return this.delegate = { iterator: ue(x), resultName: k, nextLoc: I }, this.method === "next" && (this.arg = u), X;
  } }, r;
}
function ar(u, r, o, a, d, y, w) {
  try {
    var P = u[y](w), F = P.value;
  } catch (q) {
    return void o(q);
  }
  P.done ? r(F) : Promise.resolve(F).then(a, d);
}
function br(u) {
  if (u === void 0) throw new ReferenceError("this hasn't been initialised - super() hasn't been called");
  return u;
}
function je(u) {
  return je = Object.setPrototypeOf ? Object.getPrototypeOf.bind() : function(r) {
    return r.__proto__ || Object.getPrototypeOf(r);
  }, je(u);
}
function tn() {
  return tn = typeof Reflect < "u" && Reflect.get ? Reflect.get.bind() : function(u, r, o) {
    var a = function(y, w) {
      for (; !Object.prototype.hasOwnProperty.call(y, w) && (y = je(y)) !== null; ) ;
      return y;
    }(u, r);
    if (a) {
      var d = Object.getOwnPropertyDescriptor(a, r);
      return d.get ? d.get.call(arguments.length < 3 ? u : o) : d.value;
    }
  }, tn.apply(this, arguments);
}
function nn(u, r) {
  return nn = Object.setPrototypeOf ? Object.setPrototypeOf.bind() : function(o, a) {
    return o.__proto__ = a, o;
  }, nn(u, r);
}
function Hi(u) {
  var r = function() {
    if (typeof Reflect > "u" || !Reflect.construct || Reflect.construct.sham) return !1;
    if (typeof Proxy == "function") return !0;
    try {
      return Boolean.prototype.valueOf.call(Reflect.construct(Boolean, [], function() {
      })), !0;
    } catch {
      return !1;
    }
  }();
  return function() {
    var o, a = je(u);
    if (r) {
      var d = je(this).constructor;
      o = Reflect.construct(a, arguments, d);
    } else o = a.apply(this, arguments);
    return function(y, w) {
      if (w && (Ae(w) === "object" || typeof w == "function")) return w;
      if (w !== void 0) throw new TypeError("Derived constructors may only return object or undefined");
      return br(y);
    }(this, o);
  };
}
var Ji = function(u) {
  (function(a, d) {
    if (typeof d != "function" && d !== null) throw new TypeError("Super expression must either be null or a function");
    a.prototype = Object.create(d && d.prototype, { constructor: { value: a, writable: !0, configurable: !0 } }), Object.defineProperty(a, "prototype", { writable: !1 }), d && nn(a, d);
  })(o, Zi);
  var r = Hi(o);
  function o() {
    var a, d = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 100 * Math.random() | 0;
    return mr(this, o), (a = r.call(this)).id = "BELLHOP:".concat(d), a.connected = !1, a.isChild = !0, a.connecting = !1, a.debug = !1, a.origin = "*", a._sendLater = [], a.iframe = null, a.receive = a.receive.bind(br(a)), a;
  }
  return yr(o, [{ key: "receive", value: function(a) {
    if (this.target === a.source) if (this.logDebugMessage(!0, a), a.data === "connected") this.onConnectionReceived(a.data);
    else {
      var d = a.data;
      if (typeof d == "string") try {
        d = JSON.parse(d);
      } catch (y) {
        console.warn("Bellhop error: ", y);
      }
      this.connected && Ae(d) === "object" && d.type && this.trigger(d);
    }
  } }, { key: "onConnectionReceived", value: function(a) {
    if (this.connecting = !1, this.connected = !0, !this.isChild) {
      if (!this.target) return;
      this.target.postMessage(a, this.origin);
    }
    for (var d = 0; d < this._sendLater.length; d++) {
      var y = this._sendLater[d], w = y.type, P = y.data;
      this.send(w, P);
    }
    this._sendLater.length = 0, this.trigger("connected");
  } }, { key: "connect", value: function(a) {
    var d = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : "*";
    this.connecting || (this.disconnect(), this.connecting = !0, a instanceof HTMLIFrameElement && (this.iframe = a), this.isChild = a === void 0, this.supported = !0, this.isChild && (this.supported = window != a), this.origin = d, window.addEventListener("message", this.receive), this.isChild && (window === this.target ? this.trigger("failed") : this.target.postMessage("connected", this.origin)));
  } }, { key: "disconnect", value: function() {
    this.connected = !1, this.connecting = !1, this.origin = null, this.iframe = null, this.isChild = !0, this._sendLater.length = 0, window.removeEventListener("message", this.receive);
  } }, { key: "send", value: function(a) {
    if (typeof a != "string") throw "The event type must be a string";
    var d = { type: a, data: arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {} };
    this.logDebugMessage(!1, d), this.connecting ? this._sendLater.push(d) : this.target.postMessage(JSON.stringify(d), this.origin);
  } }, { key: "fetch", value: function(a, d) {
    var y = this, w = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : {}, P = arguments.length > 3 && arguments[3] !== void 0 && arguments[3];
    if (!this.connecting && !this.connected) throw "No connection, please call connect() first";
    this.on(a, function F(q) {
      P && y.off(q.type, F), d(q);
    }), this.send(a, w);
  } }, { key: "respond", value: function(a) {
    var d = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {}, y = arguments.length > 2 && arguments[2] !== void 0 && arguments[2], w = this, P = function() {
      var F, q = (F = en().mark(function J(H) {
        return en().wrap(function(_) {
          for (; ; ) switch (_.prev = _.next) {
            case 0:
              if (y && w.off(H, P), typeof d != "function") {
                _.next = 10;
                break;
              }
              return _.t0 = w, _.t1 = H.type, _.next = 6, d();
            case 6:
              _.t2 = _.sent, _.t0.send.call(_.t0, _.t1, _.t2), _.next = 11;
              break;
            case 10:
              w.send(H.type, d);
            case 11:
            case "end":
              return _.stop();
          }
        }, J);
      }), function() {
        var J = this, H = arguments;
        return new Promise(function(_, ne) {
          var re = F.apply(J, H);
          function ie(de) {
            ar(re, _, ne, ie, X, "next", de);
          }
          function X(de) {
            ar(re, _, ne, ie, X, "throw", de);
          }
          ie(void 0);
        });
      });
      return function(J) {
        return q.apply(this, arguments);
      };
    }();
    this.on(a, P);
  } }, { key: "logDebugMessage", value: function() {
    var a = arguments.length > 0 && arguments[0] !== void 0 && arguments[0], d = arguments.length > 1 ? arguments[1] : void 0;
    this.debug && typeof this.debug == "function" ? this.debug({ isChild: this.isChild, received: a, message: d }) : this.debug && console.log("Bellhop Instance (".concat(this.isChild ? "Child" : "Parent", ") ").concat(a ? "Receieved" : "Sent"), d);
  } }, { key: "destroy", value: function() {
    tn(je(o.prototype), "destroy", this).call(this), this.disconnect(), this._sendLater.length = 0;
  } }, { key: "target", get: function() {
    return this.isChild ? window.parent : this.iframe.contentWindow;
  } }]), o;
}();
function Qi(u) {
  return u && u.__esModule && Object.prototype.hasOwnProperty.call(u, "default") ? u.default : u;
}
var bt = { exports: {} }, cr;
function Xi() {
  if (cr) return bt.exports;
  cr = 1;
  var u = typeof Reflect == "object" ? Reflect : null, r = u && typeof u.apply == "function" ? u.apply : function(T, M, v) {
    return Function.prototype.apply.call(T, M, v);
  }, o;
  u && typeof u.ownKeys == "function" ? o = u.ownKeys : Object.getOwnPropertySymbols ? o = function(T) {
    return Object.getOwnPropertyNames(T).concat(Object.getOwnPropertySymbols(T));
  } : o = function(T) {
    return Object.getOwnPropertyNames(T);
  };
  function a(S) {
    console && console.warn && console.warn(S);
  }
  var d = Number.isNaN || function(T) {
    return T !== T;
  };
  function y() {
    y.init.call(this);
  }
  bt.exports = y, bt.exports.once = de, y.EventEmitter = y, y.prototype._events = void 0, y.prototype._eventsCount = 0, y.prototype._maxListeners = void 0;
  var w = 10;
  function P(S) {
    if (typeof S != "function")
      throw new TypeError('The "listener" argument must be of type Function. Received type ' + typeof S);
  }
  Object.defineProperty(y, "defaultMaxListeners", {
    enumerable: !0,
    get: function() {
      return w;
    },
    set: function(S) {
      if (typeof S != "number" || S < 0 || d(S))
        throw new RangeError('The value of "defaultMaxListeners" is out of range. It must be a non-negative number. Received ' + S + ".");
      w = S;
    }
  }), y.init = function() {
    (this._events === void 0 || this._events === Object.getPrototypeOf(this)._events) && (this._events = /* @__PURE__ */ Object.create(null), this._eventsCount = 0), this._maxListeners = this._maxListeners || void 0;
  }, y.prototype.setMaxListeners = function(T) {
    if (typeof T != "number" || T < 0 || d(T))
      throw new RangeError('The value of "n" is out of range. It must be a non-negative number. Received ' + T + ".");
    return this._maxListeners = T, this;
  };
  function F(S) {
    return S._maxListeners === void 0 ? y.defaultMaxListeners : S._maxListeners;
  }
  y.prototype.getMaxListeners = function() {
    return F(this);
  }, y.prototype.emit = function(T) {
    for (var M = [], v = 1; v < arguments.length; v++) M.push(arguments[v]);
    var N = T === "error", Z = this._events;
    if (Z !== void 0)
      N = N && Z.error === void 0;
    else if (!N)
      return !1;
    if (N) {
      var G;
      if (M.length > 0 && (G = M[0]), G instanceof Error)
        throw G;
      var ae = new Error("Unhandled error." + (G ? " (" + G.message + ")" : ""));
      throw ae.context = G, ae;
    }
    var oe = Z[T];
    if (oe === void 0)
      return !1;
    if (typeof oe == "function")
      r(oe, this, M);
    else
      for (var ve = oe.length, ee = re(oe, ve), v = 0; v < ve; ++v)
        r(ee[v], this, M);
    return !0;
  };
  function q(S, T, M, v) {
    var N, Z, G;
    if (P(M), Z = S._events, Z === void 0 ? (Z = S._events = /* @__PURE__ */ Object.create(null), S._eventsCount = 0) : (Z.newListener !== void 0 && (S.emit(
      "newListener",
      T,
      M.listener ? M.listener : M
    ), Z = S._events), G = Z[T]), G === void 0)
      G = Z[T] = M, ++S._eventsCount;
    else if (typeof G == "function" ? G = Z[T] = v ? [M, G] : [G, M] : v ? G.unshift(M) : G.push(M), N = F(S), N > 0 && G.length > N && !G.warned) {
      G.warned = !0;
      var ae = new Error("Possible EventEmitter memory leak detected. " + G.length + " " + String(T) + " listeners added. Use emitter.setMaxListeners() to increase limit");
      ae.name = "MaxListenersExceededWarning", ae.emitter = S, ae.type = T, ae.count = G.length, a(ae);
    }
    return S;
  }
  y.prototype.addListener = function(T, M) {
    return q(this, T, M, !1);
  }, y.prototype.on = y.prototype.addListener, y.prototype.prependListener = function(T, M) {
    return q(this, T, M, !0);
  };
  function J() {
    if (!this.fired)
      return this.target.removeListener(this.type, this.wrapFn), this.fired = !0, arguments.length === 0 ? this.listener.call(this.target) : this.listener.apply(this.target, arguments);
  }
  function H(S, T, M) {
    var v = { fired: !1, wrapFn: void 0, target: S, type: T, listener: M }, N = J.bind(v);
    return N.listener = M, v.wrapFn = N, N;
  }
  y.prototype.once = function(T, M) {
    return P(M), this.on(T, H(this, T, M)), this;
  }, y.prototype.prependOnceListener = function(T, M) {
    return P(M), this.prependListener(T, H(this, T, M)), this;
  }, y.prototype.removeListener = function(T, M) {
    var v, N, Z, G, ae;
    if (P(M), N = this._events, N === void 0)
      return this;
    if (v = N[T], v === void 0)
      return this;
    if (v === M || v.listener === M)
      --this._eventsCount === 0 ? this._events = /* @__PURE__ */ Object.create(null) : (delete N[T], N.removeListener && this.emit("removeListener", T, v.listener || M));
    else if (typeof v != "function") {
      for (Z = -1, G = v.length - 1; G >= 0; G--)
        if (v[G] === M || v[G].listener === M) {
          ae = v[G].listener, Z = G;
          break;
        }
      if (Z < 0)
        return this;
      Z === 0 ? v.shift() : ie(v, Z), v.length === 1 && (N[T] = v[0]), N.removeListener !== void 0 && this.emit("removeListener", T, ae || M);
    }
    return this;
  }, y.prototype.off = y.prototype.removeListener, y.prototype.removeAllListeners = function(T) {
    var M, v, N;
    if (v = this._events, v === void 0)
      return this;
    if (v.removeListener === void 0)
      return arguments.length === 0 ? (this._events = /* @__PURE__ */ Object.create(null), this._eventsCount = 0) : v[T] !== void 0 && (--this._eventsCount === 0 ? this._events = /* @__PURE__ */ Object.create(null) : delete v[T]), this;
    if (arguments.length === 0) {
      var Z = Object.keys(v), G;
      for (N = 0; N < Z.length; ++N)
        G = Z[N], G !== "removeListener" && this.removeAllListeners(G);
      return this.removeAllListeners("removeListener"), this._events = /* @__PURE__ */ Object.create(null), this._eventsCount = 0, this;
    }
    if (M = v[T], typeof M == "function")
      this.removeListener(T, M);
    else if (M !== void 0)
      for (N = M.length - 1; N >= 0; N--)
        this.removeListener(T, M[N]);
    return this;
  };
  function _(S, T, M) {
    var v = S._events;
    if (v === void 0)
      return [];
    var N = v[T];
    return N === void 0 ? [] : typeof N == "function" ? M ? [N.listener || N] : [N] : M ? X(N) : re(N, N.length);
  }
  y.prototype.listeners = function(T) {
    return _(this, T, !0);
  }, y.prototype.rawListeners = function(T) {
    return _(this, T, !1);
  }, y.listenerCount = function(S, T) {
    return typeof S.listenerCount == "function" ? S.listenerCount(T) : ne.call(S, T);
  }, y.prototype.listenerCount = ne;
  function ne(S) {
    var T = this._events;
    if (T !== void 0) {
      var M = T[S];
      if (typeof M == "function")
        return 1;
      if (M !== void 0)
        return M.length;
    }
    return 0;
  }
  y.prototype.eventNames = function() {
    return this._eventsCount > 0 ? o(this._events) : [];
  };
  function re(S, T) {
    for (var M = new Array(T), v = 0; v < T; ++v)
      M[v] = S[v];
    return M;
  }
  function ie(S, T) {
    for (; T + 1 < S.length; T++)
      S[T] = S[T + 1];
    S.pop();
  }
  function X(S) {
    for (var T = new Array(S.length), M = 0; M < T.length; ++M)
      T[M] = S[M].listener || S[M];
    return T;
  }
  function de(S, T) {
    return new Promise(function(M, v) {
      function N(G) {
        S.removeListener(T, Z), v(G);
      }
      function Z() {
        typeof S.removeListener == "function" && S.removeListener("error", N), M([].slice.call(arguments));
      }
      ge(S, T, Z, { once: !0 }), T !== "error" && pe(S, N, { once: !0 });
    });
  }
  function pe(S, T, M) {
    typeof S.on == "function" && ge(S, "error", T, M);
  }
  function ge(S, T, M, v) {
    if (typeof S.on == "function")
      v.once ? S.once(T, M) : S.on(T, M);
    else if (typeof S.addEventListener == "function")
      S.addEventListener(T, function N(Z) {
        v.once && S.removeEventListener(T, N), M(Z);
      });
    else
      throw new TypeError('The "emitter" argument must be of type EventEmitter. Received type ' + typeof S);
  }
  return bt.exports;
}
var $i = Xi();
const Se = /* @__PURE__ */ Object.create(null);
Se.open = "0";
Se.close = "1";
Se.ping = "2";
Se.pong = "3";
Se.message = "4";
Se.upgrade = "5";
Se.noop = "6";
const Et = /* @__PURE__ */ Object.create(null);
Object.keys(Se).forEach((u) => {
  Et[Se[u]] = u;
});
const rn = { type: "error", data: "parser error" }, wr = typeof Blob == "function" || typeof Blob < "u" && Object.prototype.toString.call(Blob) === "[object BlobConstructor]", xr = typeof ArrayBuffer == "function", Er = (u) => typeof ArrayBuffer.isView == "function" ? ArrayBuffer.isView(u) : u && u.buffer instanceof ArrayBuffer, ln = ({ type: u, data: r }, o, a) => wr && r instanceof Blob ? o ? a(r) : ur(r, a) : xr && (r instanceof ArrayBuffer || Er(r)) ? o ? a(r) : ur(new Blob([r]), a) : a(Se[u] + (r || "")), ur = (u, r) => {
  const o = new FileReader();
  return o.onload = function() {
    const a = o.result.split(",")[1];
    r("b" + (a || ""));
  }, o.readAsDataURL(u);
};
function lr(u) {
  return u instanceof Uint8Array ? u : u instanceof ArrayBuffer ? new Uint8Array(u) : new Uint8Array(u.buffer, u.byteOffset, u.byteLength);
}
let Qt;
function eo(u, r) {
  if (wr && u.data instanceof Blob)
    return u.data.arrayBuffer().then(lr).then(r);
  if (xr && (u.data instanceof ArrayBuffer || Er(u.data)))
    return r(lr(u.data));
  ln(u, !1, (o) => {
    Qt || (Qt = new TextEncoder()), r(Qt.encode(o));
  });
}
const fr = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/", nt = typeof Uint8Array > "u" ? [] : new Uint8Array(256);
for (let u = 0; u < fr.length; u++)
  nt[fr.charCodeAt(u)] = u;
const to = (u) => {
  let r = u.length * 0.75, o = u.length, a, d = 0, y, w, P, F;
  u[u.length - 1] === "=" && (r--, u[u.length - 2] === "=" && r--);
  const q = new ArrayBuffer(r), J = new Uint8Array(q);
  for (a = 0; a < o; a += 4)
    y = nt[u.charCodeAt(a)], w = nt[u.charCodeAt(a + 1)], P = nt[u.charCodeAt(a + 2)], F = nt[u.charCodeAt(a + 3)], J[d++] = y << 2 | w >> 4, J[d++] = (w & 15) << 4 | P >> 2, J[d++] = (P & 3) << 6 | F & 63;
  return q;
}, no = typeof ArrayBuffer == "function", fn = (u, r) => {
  if (typeof u != "string")
    return {
      type: "message",
      data: kr(u, r)
    };
  const o = u.charAt(0);
  return o === "b" ? {
    type: "message",
    data: ro(u.substring(1), r)
  } : Et[o] ? u.length > 1 ? {
    type: Et[o],
    data: u.substring(1)
  } : {
    type: Et[o]
  } : rn;
}, ro = (u, r) => {
  if (no) {
    const o = to(u);
    return kr(o, r);
  } else
    return { base64: !0, data: u };
}, kr = (u, r) => {
  switch (r) {
    case "blob":
      return u instanceof Blob ? u : new Blob([u]);
    case "arraybuffer":
    default:
      return u instanceof ArrayBuffer ? u : u.buffer;
  }
}, Ar = "", io = (u, r) => {
  const o = u.length, a = new Array(o);
  let d = 0;
  u.forEach((y, w) => {
    ln(y, !1, (P) => {
      a[w] = P, ++d === o && r(a.join(Ar));
    });
  });
}, oo = (u, r) => {
  const o = u.split(Ar), a = [];
  for (let d = 0; d < o.length; d++) {
    const y = fn(o[d], r);
    if (a.push(y), y.type === "error")
      break;
  }
  return a;
};
function so() {
  return new TransformStream({
    transform(u, r) {
      eo(u, (o) => {
        const a = o.length;
        let d;
        if (a < 126)
          d = new Uint8Array(1), new DataView(d.buffer).setUint8(0, a);
        else if (a < 65536) {
          d = new Uint8Array(3);
          const y = new DataView(d.buffer);
          y.setUint8(0, 126), y.setUint16(1, a);
        } else {
          d = new Uint8Array(9);
          const y = new DataView(d.buffer);
          y.setUint8(0, 127), y.setBigUint64(1, BigInt(a));
        }
        u.data && typeof u.data != "string" && (d[0] |= 128), r.enqueue(d), r.enqueue(o);
      });
    }
  });
}
let Xt;
function wt(u) {
  return u.reduce((r, o) => r + o.length, 0);
}
function xt(u, r) {
  if (u[0].length === r)
    return u.shift();
  const o = new Uint8Array(r);
  let a = 0;
  for (let d = 0; d < r; d++)
    o[d] = u[0][a++], a === u[0].length && (u.shift(), a = 0);
  return u.length && a < u[0].length && (u[0] = u[0].slice(a)), o;
}
function ao(u, r) {
  Xt || (Xt = new TextDecoder());
  const o = [];
  let a = 0, d = -1, y = !1;
  return new TransformStream({
    transform(w, P) {
      for (o.push(w); ; ) {
        if (a === 0) {
          if (wt(o) < 1)
            break;
          const F = xt(o, 1);
          y = (F[0] & 128) === 128, d = F[0] & 127, d < 126 ? a = 3 : d === 126 ? a = 1 : a = 2;
        } else if (a === 1) {
          if (wt(o) < 2)
            break;
          const F = xt(o, 2);
          d = new DataView(F.buffer, F.byteOffset, F.length).getUint16(0), a = 3;
        } else if (a === 2) {
          if (wt(o) < 8)
            break;
          const F = xt(o, 8), q = new DataView(F.buffer, F.byteOffset, F.length), J = q.getUint32(0);
          if (J > Math.pow(2, 21) - 1) {
            P.enqueue(rn);
            break;
          }
          d = J * Math.pow(2, 32) + q.getUint32(4), a = 3;
        } else {
          if (wt(o) < d)
            break;
          const F = xt(o, d);
          P.enqueue(fn(y ? F : Xt.decode(F), r)), a = 0;
        }
        if (d === 0 || d > u) {
          P.enqueue(rn);
          break;
        }
      }
    }
  });
}
const Tr = 4;
function se(u) {
  if (u) return co(u);
}
function co(u) {
  for (var r in se.prototype)
    u[r] = se.prototype[r];
  return u;
}
se.prototype.on = se.prototype.addEventListener = function(u, r) {
  return this._callbacks = this._callbacks || {}, (this._callbacks["$" + u] = this._callbacks["$" + u] || []).push(r), this;
};
se.prototype.once = function(u, r) {
  function o() {
    this.off(u, o), r.apply(this, arguments);
  }
  return o.fn = r, this.on(u, o), this;
};
se.prototype.off = se.prototype.removeListener = se.prototype.removeAllListeners = se.prototype.removeEventListener = function(u, r) {
  if (this._callbacks = this._callbacks || {}, arguments.length == 0)
    return this._callbacks = {}, this;
  var o = this._callbacks["$" + u];
  if (!o) return this;
  if (arguments.length == 1)
    return delete this._callbacks["$" + u], this;
  for (var a, d = 0; d < o.length; d++)
    if (a = o[d], a === r || a.fn === r) {
      o.splice(d, 1);
      break;
    }
  return o.length === 0 && delete this._callbacks["$" + u], this;
};
se.prototype.emit = function(u) {
  this._callbacks = this._callbacks || {};
  for (var r = new Array(arguments.length - 1), o = this._callbacks["$" + u], a = 1; a < arguments.length; a++)
    r[a - 1] = arguments[a];
  if (o) {
    o = o.slice(0);
    for (var a = 0, d = o.length; a < d; ++a)
      o[a].apply(this, r);
  }
  return this;
};
se.prototype.emitReserved = se.prototype.emit;
se.prototype.listeners = function(u) {
  return this._callbacks = this._callbacks || {}, this._callbacks["$" + u] || [];
};
se.prototype.hasListeners = function(u) {
  return !!this.listeners(u).length;
};
const St = typeof Promise == "function" && typeof Promise.resolve == "function" ? (r) => Promise.resolve().then(r) : (r, o) => o(r, 0), be = typeof self < "u" ? self : typeof window < "u" ? window : Function("return this")(), uo = "arraybuffer";
function Sr(u, ...r) {
  return r.reduce((o, a) => (u.hasOwnProperty(a) && (o[a] = u[a]), o), {});
}
const lo = be.setTimeout, fo = be.clearTimeout;
function Ot(u, r) {
  r.useNativeTimers ? (u.setTimeoutFn = lo.bind(be), u.clearTimeoutFn = fo.bind(be)) : (u.setTimeoutFn = be.setTimeout.bind(be), u.clearTimeoutFn = be.clearTimeout.bind(be));
}
const ho = 1.33;
function po(u) {
  return typeof u == "string" ? go(u) : Math.ceil((u.byteLength || u.size) * ho);
}
function go(u) {
  let r = 0, o = 0;
  for (let a = 0, d = u.length; a < d; a++)
    r = u.charCodeAt(a), r < 128 ? o += 1 : r < 2048 ? o += 2 : r < 55296 || r >= 57344 ? o += 3 : (a++, o += 4);
  return o;
}
function Or() {
  return Date.now().toString(36).substring(3) + Math.random().toString(36).substring(2, 5);
}
function vo(u) {
  let r = "";
  for (let o in u)
    u.hasOwnProperty(o) && (r.length && (r += "&"), r += encodeURIComponent(o) + "=" + encodeURIComponent(u[o]));
  return r;
}
function mo(u) {
  let r = {}, o = u.split("&");
  for (let a = 0, d = o.length; a < d; a++) {
    let y = o[a].split("=");
    r[decodeURIComponent(y[0])] = decodeURIComponent(y[1]);
  }
  return r;
}
class yo extends Error {
  constructor(r, o, a) {
    super(r), this.description = o, this.context = a, this.type = "TransportError";
  }
}
class hn extends se {
  /**
   * Transport abstract constructor.
   *
   * @param {Object} opts - options
   * @protected
   */
  constructor(r) {
    super(), this.writable = !1, Ot(this, r), this.opts = r, this.query = r.query, this.socket = r.socket, this.supportsBinary = !r.forceBase64;
  }
  /**
   * Emits an error.
   *
   * @param {String} reason
   * @param description
   * @param context - the error context
   * @return {Transport} for chaining
   * @protected
   */
  onError(r, o, a) {
    return super.emitReserved("error", new yo(r, o, a)), this;
  }
  /**
   * Opens the transport.
   */
  open() {
    return this.readyState = "opening", this.doOpen(), this;
  }
  /**
   * Closes the transport.
   */
  close() {
    return (this.readyState === "opening" || this.readyState === "open") && (this.doClose(), this.onClose()), this;
  }
  /**
   * Sends multiple packets.
   *
   * @param {Array} packets
   */
  send(r) {
    this.readyState === "open" && this.write(r);
  }
  /**
   * Called upon open
   *
   * @protected
   */
  onOpen() {
    this.readyState = "open", this.writable = !0, super.emitReserved("open");
  }
  /**
   * Called with data.
   *
   * @param {String} data
   * @protected
   */
  onData(r) {
    const o = fn(r, this.socket.binaryType);
    this.onPacket(o);
  }
  /**
   * Called with a decoded packet.
   *
   * @protected
   */
  onPacket(r) {
    super.emitReserved("packet", r);
  }
  /**
   * Called upon close.
   *
   * @protected
   */
  onClose(r) {
    this.readyState = "closed", super.emitReserved("close", r);
  }
  /**
   * Pauses the transport, in order not to lose packets during an upgrade.
   *
   * @param onPause
   */
  pause(r) {
  }
  createUri(r, o = {}) {
    return r + "://" + this._hostname() + this._port() + this.opts.path + this._query(o);
  }
  _hostname() {
    const r = this.opts.hostname;
    return r.indexOf(":") === -1 ? r : "[" + r + "]";
  }
  _port() {
    return this.opts.port && (this.opts.secure && +(this.opts.port !== 443) || !this.opts.secure && Number(this.opts.port) !== 80) ? ":" + this.opts.port : "";
  }
  _query(r) {
    const o = vo(r);
    return o.length ? "?" + o : "";
  }
}
class bo extends hn {
  constructor() {
    super(...arguments), this._polling = !1;
  }
  get name() {
    return "polling";
  }
  /**
   * Opens the socket (triggers polling). We write a PING message to determine
   * when the transport is open.
   *
   * @protected
   */
  doOpen() {
    this._poll();
  }
  /**
   * Pauses polling.
   *
   * @param {Function} onPause - callback upon buffers are flushed and transport is paused
   * @package
   */
  pause(r) {
    this.readyState = "pausing";
    const o = () => {
      this.readyState = "paused", r();
    };
    if (this._polling || !this.writable) {
      let a = 0;
      this._polling && (a++, this.once("pollComplete", function() {
        --a || o();
      })), this.writable || (a++, this.once("drain", function() {
        --a || o();
      }));
    } else
      o();
  }
  /**
   * Starts polling cycle.
   *
   * @private
   */
  _poll() {
    this._polling = !0, this.doPoll(), this.emitReserved("poll");
  }
  /**
   * Overloads onData to detect payloads.
   *
   * @protected
   */
  onData(r) {
    const o = (a) => {
      if (this.readyState === "opening" && a.type === "open" && this.onOpen(), a.type === "close")
        return this.onClose({ description: "transport closed by the server" }), !1;
      this.onPacket(a);
    };
    oo(r, this.socket.binaryType).forEach(o), this.readyState !== "closed" && (this._polling = !1, this.emitReserved("pollComplete"), this.readyState === "open" && this._poll());
  }
  /**
   * For polling, send a close packet.
   *
   * @protected
   */
  doClose() {
    const r = () => {
      this.write([{ type: "close" }]);
    };
    this.readyState === "open" ? r() : this.once("open", r);
  }
  /**
   * Writes a packets payload.
   *
   * @param {Array} packets - data packets
   * @protected
   */
  write(r) {
    this.writable = !1, io(r, (o) => {
      this.doWrite(o, () => {
        this.writable = !0, this.emitReserved("drain");
      });
    });
  }
  /**
   * Generates uri for connection.
   *
   * @private
   */
  uri() {
    const r = this.opts.secure ? "https" : "http", o = this.query || {};
    return this.opts.timestampRequests !== !1 && (o[this.opts.timestampParam] = Or()), !this.supportsBinary && !o.sid && (o.b64 = 1), this.createUri(r, o);
  }
}
let Mr = !1;
try {
  Mr = typeof XMLHttpRequest < "u" && "withCredentials" in new XMLHttpRequest();
} catch {
}
const wo = Mr;
function xo() {
}
class Eo extends bo {
  /**
   * XHR Polling constructor.
   *
   * @param {Object} opts
   * @package
   */
  constructor(r) {
    if (super(r), typeof location < "u") {
      const o = location.protocol === "https:";
      let a = location.port;
      a || (a = o ? "443" : "80"), this.xd = typeof location < "u" && r.hostname !== location.hostname || a !== r.port;
    }
  }
  /**
   * Sends data.
   *
   * @param {String} data to send.
   * @param {Function} called upon flush.
   * @private
   */
  doWrite(r, o) {
    const a = this.request({
      method: "POST",
      data: r
    });
    a.on("success", o), a.on("error", (d, y) => {
      this.onError("xhr post error", d, y);
    });
  }
  /**
   * Starts a poll cycle.
   *
   * @private
   */
  doPoll() {
    const r = this.request();
    r.on("data", this.onData.bind(this)), r.on("error", (o, a) => {
      this.onError("xhr poll error", o, a);
    }), this.pollXhr = r;
  }
}
class Te extends se {
  /**
   * Request constructor
   *
   * @param {Object} options
   * @package
   */
  constructor(r, o, a) {
    super(), this.createRequest = r, Ot(this, a), this._opts = a, this._method = a.method || "GET", this._uri = o, this._data = a.data !== void 0 ? a.data : null, this._create();
  }
  /**
   * Creates the XHR object and sends the request.
   *
   * @private
   */
  _create() {
    var r;
    const o = Sr(this._opts, "agent", "pfx", "key", "passphrase", "cert", "ca", "ciphers", "rejectUnauthorized", "autoUnref");
    o.xdomain = !!this._opts.xd;
    const a = this._xhr = this.createRequest(o);
    try {
      a.open(this._method, this._uri, !0);
      try {
        if (this._opts.extraHeaders) {
          a.setDisableHeaderCheck && a.setDisableHeaderCheck(!0);
          for (let d in this._opts.extraHeaders)
            this._opts.extraHeaders.hasOwnProperty(d) && a.setRequestHeader(d, this._opts.extraHeaders[d]);
        }
      } catch {
      }
      if (this._method === "POST")
        try {
          a.setRequestHeader("Content-type", "text/plain;charset=UTF-8");
        } catch {
        }
      try {
        a.setRequestHeader("Accept", "*/*");
      } catch {
      }
      (r = this._opts.cookieJar) === null || r === void 0 || r.addCookies(a), "withCredentials" in a && (a.withCredentials = this._opts.withCredentials), this._opts.requestTimeout && (a.timeout = this._opts.requestTimeout), a.onreadystatechange = () => {
        var d;
        a.readyState === 3 && ((d = this._opts.cookieJar) === null || d === void 0 || d.parseCookies(
          // @ts-ignore
          a.getResponseHeader("set-cookie")
        )), a.readyState === 4 && (a.status === 200 || a.status === 1223 ? this._onLoad() : this.setTimeoutFn(() => {
          this._onError(typeof a.status == "number" ? a.status : 0);
        }, 0));
      }, a.send(this._data);
    } catch (d) {
      this.setTimeoutFn(() => {
        this._onError(d);
      }, 0);
      return;
    }
    typeof document < "u" && (this._index = Te.requestsCount++, Te.requests[this._index] = this);
  }
  /**
   * Called upon error.
   *
   * @private
   */
  _onError(r) {
    this.emitReserved("error", r, this._xhr), this._cleanup(!0);
  }
  /**
   * Cleans up house.
   *
   * @private
   */
  _cleanup(r) {
    if (!(typeof this._xhr > "u" || this._xhr === null)) {
      if (this._xhr.onreadystatechange = xo, r)
        try {
          this._xhr.abort();
        } catch {
        }
      typeof document < "u" && delete Te.requests[this._index], this._xhr = null;
    }
  }
  /**
   * Called upon load.
   *
   * @private
   */
  _onLoad() {
    const r = this._xhr.responseText;
    r !== null && (this.emitReserved("data", r), this.emitReserved("success"), this._cleanup());
  }
  /**
   * Aborts the request.
   *
   * @package
   */
  abort() {
    this._cleanup();
  }
}
Te.requestsCount = 0;
Te.requests = {};
if (typeof document < "u") {
  if (typeof attachEvent == "function")
    attachEvent("onunload", hr);
  else if (typeof addEventListener == "function") {
    const u = "onpagehide" in be ? "pagehide" : "unload";
    addEventListener(u, hr, !1);
  }
}
function hr() {
  for (let u in Te.requests)
    Te.requests.hasOwnProperty(u) && Te.requests[u].abort();
}
const ko = function() {
  const u = Ir({
    xdomain: !1
  });
  return u && u.responseType !== null;
}();
class Ao extends Eo {
  constructor(r) {
    super(r);
    const o = r && r.forceBase64;
    this.supportsBinary = ko && !o;
  }
  request(r = {}) {
    return Object.assign(r, { xd: this.xd }, this.opts), new Te(Ir, this.uri(), r);
  }
}
function Ir(u) {
  const r = u.xdomain;
  try {
    if (typeof XMLHttpRequest < "u" && (!r || wo))
      return new XMLHttpRequest();
  } catch {
  }
  if (!r)
    try {
      return new be[["Active"].concat("Object").join("X")]("Microsoft.XMLHTTP");
    } catch {
    }
}
const Pr = typeof navigator < "u" && typeof navigator.product == "string" && navigator.product.toLowerCase() === "reactnative";
class To extends hn {
  get name() {
    return "websocket";
  }
  doOpen() {
    const r = this.uri(), o = this.opts.protocols, a = Pr ? {} : Sr(this.opts, "agent", "perMessageDeflate", "pfx", "key", "passphrase", "cert", "ca", "ciphers", "rejectUnauthorized", "localAddress", "protocolVersion", "origin", "maxPayload", "family", "checkServerIdentity");
    this.opts.extraHeaders && (a.headers = this.opts.extraHeaders);
    try {
      this.ws = this.createSocket(r, o, a);
    } catch (d) {
      return this.emitReserved("error", d);
    }
    this.ws.binaryType = this.socket.binaryType, this.addEventListeners();
  }
  /**
   * Adds event listeners to the socket
   *
   * @private
   */
  addEventListeners() {
    this.ws.onopen = () => {
      this.opts.autoUnref && this.ws._socket.unref(), this.onOpen();
    }, this.ws.onclose = (r) => this.onClose({
      description: "websocket connection closed",
      context: r
    }), this.ws.onmessage = (r) => this.onData(r.data), this.ws.onerror = (r) => this.onError("websocket error", r);
  }
  write(r) {
    this.writable = !1;
    for (let o = 0; o < r.length; o++) {
      const a = r[o], d = o === r.length - 1;
      ln(a, this.supportsBinary, (y) => {
        try {
          this.doWrite(a, y);
        } catch {
        }
        d && St(() => {
          this.writable = !0, this.emitReserved("drain");
        }, this.setTimeoutFn);
      });
    }
  }
  doClose() {
    typeof this.ws < "u" && (this.ws.onerror = () => {
    }, this.ws.close(), this.ws = null);
  }
  /**
   * Generates uri for connection.
   *
   * @private
   */
  uri() {
    const r = this.opts.secure ? "wss" : "ws", o = this.query || {};
    return this.opts.timestampRequests && (o[this.opts.timestampParam] = Or()), this.supportsBinary || (o.b64 = 1), this.createUri(r, o);
  }
}
const $t = be.WebSocket || be.MozWebSocket;
class So extends To {
  createSocket(r, o, a) {
    return Pr ? new $t(r, o, a) : o ? new $t(r, o) : new $t(r);
  }
  doWrite(r, o) {
    this.ws.send(o);
  }
}
class Oo extends hn {
  get name() {
    return "webtransport";
  }
  doOpen() {
    try {
      this._transport = new WebTransport(this.createUri("https"), this.opts.transportOptions[this.name]);
    } catch (r) {
      return this.emitReserved("error", r);
    }
    this._transport.closed.then(() => {
      this.onClose();
    }).catch((r) => {
      this.onError("webtransport error", r);
    }), this._transport.ready.then(() => {
      this._transport.createBidirectionalStream().then((r) => {
        const o = ao(Number.MAX_SAFE_INTEGER, this.socket.binaryType), a = r.readable.pipeThrough(o).getReader(), d = so();
        d.readable.pipeTo(r.writable), this._writer = d.writable.getWriter();
        const y = () => {
          a.read().then(({ done: P, value: F }) => {
            P || (this.onPacket(F), y());
          }).catch((P) => {
          });
        };
        y();
        const w = { type: "open" };
        this.query.sid && (w.data = `{"sid":"${this.query.sid}"}`), this._writer.write(w).then(() => this.onOpen());
      });
    });
  }
  write(r) {
    this.writable = !1;
    for (let o = 0; o < r.length; o++) {
      const a = r[o], d = o === r.length - 1;
      this._writer.write(a).then(() => {
        d && St(() => {
          this.writable = !0, this.emitReserved("drain");
        }, this.setTimeoutFn);
      });
    }
  }
  doClose() {
    var r;
    (r = this._transport) === null || r === void 0 || r.close();
  }
}
const Mo = {
  websocket: So,
  webtransport: Oo,
  polling: Ao
}, Io = /^(?:(?![^:@\/?#]+:[^:@\/]*@)(http|https|ws|wss):\/\/)?((?:(([^:@\/?#]*)(?::([^:@\/?#]*))?)?@)?((?:[a-f0-9]{0,4}:){2,7}[a-f0-9]{0,4}|[^:\/?#]*)(?::(\d*))?)(((\/(?:[^?#](?![^?#\/]*\.[^?#\/.]+(?:[?#]|$)))*\/?)?([^?#\/]*))(?:\?([^#]*))?(?:#(.*))?)/, Po = [
  "source",
  "protocol",
  "authority",
  "userInfo",
  "user",
  "password",
  "host",
  "port",
  "relative",
  "path",
  "directory",
  "file",
  "query",
  "anchor"
];
function on(u) {
  if (u.length > 8e3)
    throw "URI too long";
  const r = u, o = u.indexOf("["), a = u.indexOf("]");
  o != -1 && a != -1 && (u = u.substring(0, o) + u.substring(o, a).replace(/:/g, ";") + u.substring(a, u.length));
  let d = Io.exec(u || ""), y = {}, w = 14;
  for (; w--; )
    y[Po[w]] = d[w] || "";
  return o != -1 && a != -1 && (y.source = r, y.host = y.host.substring(1, y.host.length - 1).replace(/;/g, ":"), y.authority = y.authority.replace("[", "").replace("]", "").replace(/;/g, ":"), y.ipv6uri = !0), y.pathNames = Co(y, y.path), y.queryKey = Ro(y, y.query), y;
}
function Co(u, r) {
  const o = /\/{2,9}/g, a = r.replace(o, "/").split("/");
  return (r.slice(0, 1) == "/" || r.length === 0) && a.splice(0, 1), r.slice(-1) == "/" && a.splice(a.length - 1, 1), a;
}
function Ro(u, r) {
  const o = {};
  return r.replace(/(?:^|&)([^&=]*)=?([^&]*)/g, function(a, d, y) {
    d && (o[d] = y);
  }), o;
}
const sn = typeof addEventListener == "function" && typeof removeEventListener == "function", kt = [];
sn && addEventListener("offline", () => {
  kt.forEach((u) => u());
}, !1);
class Le extends se {
  /**
   * Socket constructor.
   *
   * @param {String|Object} uri - uri or options
   * @param {Object} opts - options
   */
  constructor(r, o) {
    if (super(), this.binaryType = uo, this.writeBuffer = [], this._prevBufferLen = 0, this._pingInterval = -1, this._pingTimeout = -1, this._maxPayload = -1, this._pingTimeoutTime = 1 / 0, r && typeof r == "object" && (o = r, r = null), r) {
      const a = on(r);
      o.hostname = a.host, o.secure = a.protocol === "https" || a.protocol === "wss", o.port = a.port, a.query && (o.query = a.query);
    } else o.host && (o.hostname = on(o.host).host);
    Ot(this, o), this.secure = o.secure != null ? o.secure : typeof location < "u" && location.protocol === "https:", o.hostname && !o.port && (o.port = this.secure ? "443" : "80"), this.hostname = o.hostname || (typeof location < "u" ? location.hostname : "localhost"), this.port = o.port || (typeof location < "u" && location.port ? location.port : this.secure ? "443" : "80"), this.transports = [], this._transportsByName = {}, o.transports.forEach((a) => {
      const d = a.prototype.name;
      this.transports.push(d), this._transportsByName[d] = a;
    }), this.opts = Object.assign({
      path: "/engine.io",
      agent: !1,
      withCredentials: !1,
      upgrade: !0,
      timestampParam: "t",
      rememberUpgrade: !1,
      addTrailingSlash: !0,
      rejectUnauthorized: !0,
      perMessageDeflate: {
        threshold: 1024
      },
      transportOptions: {},
      closeOnBeforeunload: !1
    }, o), this.opts.path = this.opts.path.replace(/\/$/, "") + (this.opts.addTrailingSlash ? "/" : ""), typeof this.opts.query == "string" && (this.opts.query = mo(this.opts.query)), sn && (this.opts.closeOnBeforeunload && (this._beforeunloadEventListener = () => {
      this.transport && (this.transport.removeAllListeners(), this.transport.close());
    }, addEventListener("beforeunload", this._beforeunloadEventListener, !1)), this.hostname !== "localhost" && (this._offlineEventListener = () => {
      this._onClose("transport close", {
        description: "network connection lost"
      });
    }, kt.push(this._offlineEventListener))), this.opts.withCredentials && (this._cookieJar = void 0), this._open();
  }
  /**
   * Creates transport of the given type.
   *
   * @param {String} name - transport name
   * @return {Transport}
   * @private
   */
  createTransport(r) {
    const o = Object.assign({}, this.opts.query);
    o.EIO = Tr, o.transport = r, this.id && (o.sid = this.id);
    const a = Object.assign({}, this.opts, {
      query: o,
      socket: this,
      hostname: this.hostname,
      secure: this.secure,
      port: this.port
    }, this.opts.transportOptions[r]);
    return new this._transportsByName[r](a);
  }
  /**
   * Initializes transport to use and starts probe.
   *
   * @private
   */
  _open() {
    if (this.transports.length === 0) {
      this.setTimeoutFn(() => {
        this.emitReserved("error", "No transports available");
      }, 0);
      return;
    }
    const r = this.opts.rememberUpgrade && Le.priorWebsocketSuccess && this.transports.indexOf("websocket") !== -1 ? "websocket" : this.transports[0];
    this.readyState = "opening";
    const o = this.createTransport(r);
    o.open(), this.setTransport(o);
  }
  /**
   * Sets the current transport. Disables the existing one (if any).
   *
   * @private
   */
  setTransport(r) {
    this.transport && this.transport.removeAllListeners(), this.transport = r, r.on("drain", this._onDrain.bind(this)).on("packet", this._onPacket.bind(this)).on("error", this._onError.bind(this)).on("close", (o) => this._onClose("transport close", o));
  }
  /**
   * Called when connection is deemed open.
   *
   * @private
   */
  onOpen() {
    this.readyState = "open", Le.priorWebsocketSuccess = this.transport.name === "websocket", this.emitReserved("open"), this.flush();
  }
  /**
   * Handles a packet.
   *
   * @private
   */
  _onPacket(r) {
    if (this.readyState === "opening" || this.readyState === "open" || this.readyState === "closing")
      switch (this.emitReserved("packet", r), this.emitReserved("heartbeat"), r.type) {
        case "open":
          this.onHandshake(JSON.parse(r.data));
          break;
        case "ping":
          this._sendPacket("pong"), this.emitReserved("ping"), this.emitReserved("pong"), this._resetPingTimeout();
          break;
        case "error":
          const o = new Error("server error");
          o.code = r.data, this._onError(o);
          break;
        case "message":
          this.emitReserved("data", r.data), this.emitReserved("message", r.data);
          break;
      }
  }
  /**
   * Called upon handshake completion.
   *
   * @param {Object} data - handshake obj
   * @private
   */
  onHandshake(r) {
    this.emitReserved("handshake", r), this.id = r.sid, this.transport.query.sid = r.sid, this._pingInterval = r.pingInterval, this._pingTimeout = r.pingTimeout, this._maxPayload = r.maxPayload, this.onOpen(), this.readyState !== "closed" && this._resetPingTimeout();
  }
  /**
   * Sets and resets ping timeout timer based on server pings.
   *
   * @private
   */
  _resetPingTimeout() {
    this.clearTimeoutFn(this._pingTimeoutTimer);
    const r = this._pingInterval + this._pingTimeout;
    this._pingTimeoutTime = Date.now() + r, this._pingTimeoutTimer = this.setTimeoutFn(() => {
      this._onClose("ping timeout");
    }, r), this.opts.autoUnref && this._pingTimeoutTimer.unref();
  }
  /**
   * Called on `drain` event
   *
   * @private
   */
  _onDrain() {
    this.writeBuffer.splice(0, this._prevBufferLen), this._prevBufferLen = 0, this.writeBuffer.length === 0 ? this.emitReserved("drain") : this.flush();
  }
  /**
   * Flush write buffers.
   *
   * @private
   */
  flush() {
    if (this.readyState !== "closed" && this.transport.writable && !this.upgrading && this.writeBuffer.length) {
      const r = this._getWritablePackets();
      this.transport.send(r), this._prevBufferLen = r.length, this.emitReserved("flush");
    }
  }
  /**
   * Ensure the encoded size of the writeBuffer is below the maxPayload value sent by the server (only for HTTP
   * long-polling)
   *
   * @private
   */
  _getWritablePackets() {
    if (!(this._maxPayload && this.transport.name === "polling" && this.writeBuffer.length > 1))
      return this.writeBuffer;
    let o = 1;
    for (let a = 0; a < this.writeBuffer.length; a++) {
      const d = this.writeBuffer[a].data;
      if (d && (o += po(d)), a > 0 && o > this._maxPayload)
        return this.writeBuffer.slice(0, a);
      o += 2;
    }
    return this.writeBuffer;
  }
  /**
   * Checks whether the heartbeat timer has expired but the socket has not yet been notified.
   *
   * Note: this method is private for now because it does not really fit the WebSocket API, but if we put it in the
   * `write()` method then the message would not be buffered by the Socket.IO client.
   *
   * @return {boolean}
   * @private
   */
  /* private */
  _hasPingExpired() {
    if (!this._pingTimeoutTime)
      return !0;
    const r = Date.now() > this._pingTimeoutTime;
    return r && (this._pingTimeoutTime = 0, St(() => {
      this._onClose("ping timeout");
    }, this.setTimeoutFn)), r;
  }
  /**
   * Sends a message.
   *
   * @param {String} msg - message.
   * @param {Object} options.
   * @param {Function} fn - callback function.
   * @return {Socket} for chaining.
   */
  write(r, o, a) {
    return this._sendPacket("message", r, o, a), this;
  }
  /**
   * Sends a message. Alias of {@link Socket#write}.
   *
   * @param {String} msg - message.
   * @param {Object} options.
   * @param {Function} fn - callback function.
   * @return {Socket} for chaining.
   */
  send(r, o, a) {
    return this._sendPacket("message", r, o, a), this;
  }
  /**
   * Sends a packet.
   *
   * @param {String} type: packet type.
   * @param {String} data.
   * @param {Object} options.
   * @param {Function} fn - callback function.
   * @private
   */
  _sendPacket(r, o, a, d) {
    if (typeof o == "function" && (d = o, o = void 0), typeof a == "function" && (d = a, a = null), this.readyState === "closing" || this.readyState === "closed")
      return;
    a = a || {}, a.compress = a.compress !== !1;
    const y = {
      type: r,
      data: o,
      options: a
    };
    this.emitReserved("packetCreate", y), this.writeBuffer.push(y), d && this.once("flush", d), this.flush();
  }
  /**
   * Closes the connection.
   */
  close() {
    const r = () => {
      this._onClose("forced close"), this.transport.close();
    }, o = () => {
      this.off("upgrade", o), this.off("upgradeError", o), r();
    }, a = () => {
      this.once("upgrade", o), this.once("upgradeError", o);
    };
    return (this.readyState === "opening" || this.readyState === "open") && (this.readyState = "closing", this.writeBuffer.length ? this.once("drain", () => {
      this.upgrading ? a() : r();
    }) : this.upgrading ? a() : r()), this;
  }
  /**
   * Called upon transport error
   *
   * @private
   */
  _onError(r) {
    if (Le.priorWebsocketSuccess = !1, this.opts.tryAllTransports && this.transports.length > 1 && this.readyState === "opening")
      return this.transports.shift(), this._open();
    this.emitReserved("error", r), this._onClose("transport error", r);
  }
  /**
   * Called upon transport close.
   *
   * @private
   */
  _onClose(r, o) {
    if (this.readyState === "opening" || this.readyState === "open" || this.readyState === "closing") {
      if (this.clearTimeoutFn(this._pingTimeoutTimer), this.transport.removeAllListeners("close"), this.transport.close(), this.transport.removeAllListeners(), sn && (this._beforeunloadEventListener && removeEventListener("beforeunload", this._beforeunloadEventListener, !1), this._offlineEventListener)) {
        const a = kt.indexOf(this._offlineEventListener);
        a !== -1 && kt.splice(a, 1);
      }
      this.readyState = "closed", this.id = null, this.emitReserved("close", r, o), this.writeBuffer = [], this._prevBufferLen = 0;
    }
  }
}
Le.protocol = Tr;
class Do extends Le {
  constructor() {
    super(...arguments), this._upgrades = [];
  }
  onOpen() {
    if (super.onOpen(), this.readyState === "open" && this.opts.upgrade)
      for (let r = 0; r < this._upgrades.length; r++)
        this._probe(this._upgrades[r]);
  }
  /**
   * Probes a transport.
   *
   * @param {String} name - transport name
   * @private
   */
  _probe(r) {
    let o = this.createTransport(r), a = !1;
    Le.priorWebsocketSuccess = !1;
    const d = () => {
      a || (o.send([{ type: "ping", data: "probe" }]), o.once("packet", (H) => {
        if (!a)
          if (H.type === "pong" && H.data === "probe") {
            if (this.upgrading = !0, this.emitReserved("upgrading", o), !o)
              return;
            Le.priorWebsocketSuccess = o.name === "websocket", this.transport.pause(() => {
              a || this.readyState !== "closed" && (J(), this.setTransport(o), o.send([{ type: "upgrade" }]), this.emitReserved("upgrade", o), o = null, this.upgrading = !1, this.flush());
            });
          } else {
            const _ = new Error("probe error");
            _.transport = o.name, this.emitReserved("upgradeError", _);
          }
      }));
    };
    function y() {
      a || (a = !0, J(), o.close(), o = null);
    }
    const w = (H) => {
      const _ = new Error("probe error: " + H);
      _.transport = o.name, y(), this.emitReserved("upgradeError", _);
    };
    function P() {
      w("transport closed");
    }
    function F() {
      w("socket closed");
    }
    function q(H) {
      o && H.name !== o.name && y();
    }
    const J = () => {
      o.removeListener("open", d), o.removeListener("error", w), o.removeListener("close", P), this.off("close", F), this.off("upgrading", q);
    };
    o.once("open", d), o.once("error", w), o.once("close", P), this.once("close", F), this.once("upgrading", q), this._upgrades.indexOf("webtransport") !== -1 && r !== "webtransport" ? this.setTimeoutFn(() => {
      a || o.open();
    }, 200) : o.open();
  }
  onHandshake(r) {
    this._upgrades = this._filterUpgrades(r.upgrades), super.onHandshake(r);
  }
  /**
   * Filters upgrades, returning only those matching client transports.
   *
   * @param {Array} upgrades - server upgrades
   * @private
   */
  _filterUpgrades(r) {
    const o = [];
    for (let a = 0; a < r.length; a++)
      ~this.transports.indexOf(r[a]) && o.push(r[a]);
    return o;
  }
}
let Bo = class extends Do {
  constructor(r, o = {}) {
    const a = typeof r == "object" ? r : o;
    (!a.transports || a.transports && typeof a.transports[0] == "string") && (a.transports = (a.transports || ["polling", "websocket", "webtransport"]).map((d) => Mo[d]).filter((d) => !!d)), super(r, a);
  }
};
function Lo(u, r = "", o) {
  let a = u;
  o = o || typeof location < "u" && location, u == null && (u = o.protocol + "//" + o.host), typeof u == "string" && (u.charAt(0) === "/" && (u.charAt(1) === "/" ? u = o.protocol + u : u = o.host + u), /^(https?|wss?):\/\//.test(u) || (typeof o < "u" ? u = o.protocol + "//" + u : u = "https://" + u), a = on(u)), a.port || (/^(http|ws)$/.test(a.protocol) ? a.port = "80" : /^(http|ws)s$/.test(a.protocol) && (a.port = "443")), a.path = a.path || "/";
  const y = a.host.indexOf(":") !== -1 ? "[" + a.host + "]" : a.host;
  return a.id = a.protocol + "://" + y + ":" + a.port + r, a.href = a.protocol + "://" + y + (o && o.port === a.port ? "" : ":" + a.port), a;
}
const _o = typeof ArrayBuffer == "function", Fo = (u) => typeof ArrayBuffer.isView == "function" ? ArrayBuffer.isView(u) : u.buffer instanceof ArrayBuffer, Cr = Object.prototype.toString, No = typeof Blob == "function" || typeof Blob < "u" && Cr.call(Blob) === "[object BlobConstructor]", Yo = typeof File == "function" || typeof File < "u" && Cr.call(File) === "[object FileConstructor]";
function pn(u) {
  return _o && (u instanceof ArrayBuffer || Fo(u)) || No && u instanceof Blob || Yo && u instanceof File;
}
function At(u, r) {
  if (!u || typeof u != "object")
    return !1;
  if (Array.isArray(u)) {
    for (let o = 0, a = u.length; o < a; o++)
      if (At(u[o]))
        return !0;
    return !1;
  }
  if (pn(u))
    return !0;
  if (u.toJSON && typeof u.toJSON == "function" && arguments.length === 1)
    return At(u.toJSON(), !0);
  for (const o in u)
    if (Object.prototype.hasOwnProperty.call(u, o) && At(u[o]))
      return !0;
  return !1;
}
function zo(u) {
  const r = [], o = u.data, a = u;
  return a.data = an(o, r), a.attachments = r.length, { packet: a, buffers: r };
}
function an(u, r) {
  if (!u)
    return u;
  if (pn(u)) {
    const o = { _placeholder: !0, num: r.length };
    return r.push(u), o;
  } else if (Array.isArray(u)) {
    const o = new Array(u.length);
    for (let a = 0; a < u.length; a++)
      o[a] = an(u[a], r);
    return o;
  } else if (typeof u == "object" && !(u instanceof Date)) {
    const o = {};
    for (const a in u)
      Object.prototype.hasOwnProperty.call(u, a) && (o[a] = an(u[a], r));
    return o;
  }
  return u;
}
function jo(u, r) {
  return u.data = cn(u.data, r), delete u.attachments, u;
}
function cn(u, r) {
  if (!u)
    return u;
  if (u && u._placeholder === !0) {
    if (typeof u.num == "number" && u.num >= 0 && u.num < r.length)
      return r[u.num];
    throw new Error("illegal attachments");
  } else if (Array.isArray(u))
    for (let o = 0; o < u.length; o++)
      u[o] = cn(u[o], r);
  else if (typeof u == "object")
    for (const o in u)
      Object.prototype.hasOwnProperty.call(u, o) && (u[o] = cn(u[o], r));
  return u;
}
const Go = [
  "connect",
  "connect_error",
  "disconnect",
  "disconnecting",
  "newListener",
  "removeListener"
  // used by the Node.js EventEmitter
], Vo = 5;
var K;
(function(u) {
  u[u.CONNECT = 0] = "CONNECT", u[u.DISCONNECT = 1] = "DISCONNECT", u[u.EVENT = 2] = "EVENT", u[u.ACK = 3] = "ACK", u[u.CONNECT_ERROR = 4] = "CONNECT_ERROR", u[u.BINARY_EVENT = 5] = "BINARY_EVENT", u[u.BINARY_ACK = 6] = "BINARY_ACK";
})(K || (K = {}));
class Uo {
  /**
   * Encoder constructor
   *
   * @param {function} replacer - custom replacer to pass down to JSON.parse
   */
  constructor(r) {
    this.replacer = r;
  }
  /**
   * Encode a packet as a single string if non-binary, or as a
   * buffer sequence, depending on packet type.
   *
   * @param {Object} obj - packet object
   */
  encode(r) {
    return (r.type === K.EVENT || r.type === K.ACK) && At(r) ? this.encodeAsBinary({
      type: r.type === K.EVENT ? K.BINARY_EVENT : K.BINARY_ACK,
      nsp: r.nsp,
      data: r.data,
      id: r.id
    }) : [this.encodeAsString(r)];
  }
  /**
   * Encode packet as string.
   */
  encodeAsString(r) {
    let o = "" + r.type;
    return (r.type === K.BINARY_EVENT || r.type === K.BINARY_ACK) && (o += r.attachments + "-"), r.nsp && r.nsp !== "/" && (o += r.nsp + ","), r.id != null && (o += r.id), r.data != null && (o += JSON.stringify(r.data, this.replacer)), o;
  }
  /**
   * Encode packet as 'buffer sequence' by removing blobs, and
   * deconstructing packet into object with placeholders and
   * a list of buffers.
   */
  encodeAsBinary(r) {
    const o = zo(r), a = this.encodeAsString(o.packet), d = o.buffers;
    return d.unshift(a), d;
  }
}
function pr(u) {
  return Object.prototype.toString.call(u) === "[object Object]";
}
class dn extends se {
  /**
   * Decoder constructor
   *
   * @param {function} reviver - custom reviver to pass down to JSON.stringify
   */
  constructor(r) {
    super(), this.reviver = r;
  }
  /**
   * Decodes an encoded packet string into packet JSON.
   *
   * @param {String} obj - encoded packet
   */
  add(r) {
    let o;
    if (typeof r == "string") {
      if (this.reconstructor)
        throw new Error("got plaintext data when reconstructing a packet");
      o = this.decodeString(r);
      const a = o.type === K.BINARY_EVENT;
      a || o.type === K.BINARY_ACK ? (o.type = a ? K.EVENT : K.ACK, this.reconstructor = new qo(o), o.attachments === 0 && super.emitReserved("decoded", o)) : super.emitReserved("decoded", o);
    } else if (pn(r) || r.base64)
      if (this.reconstructor)
        o = this.reconstructor.takeBinaryData(r), o && (this.reconstructor = null, super.emitReserved("decoded", o));
      else
        throw new Error("got binary data when not reconstructing a packet");
    else
      throw new Error("Unknown type: " + r);
  }
  /**
   * Decode a packet String (JSON data)
   *
   * @param {String} str
   * @return {Object} packet
   */
  decodeString(r) {
    let o = 0;
    const a = {
      type: Number(r.charAt(0))
    };
    if (K[a.type] === void 0)
      throw new Error("unknown packet type " + a.type);
    if (a.type === K.BINARY_EVENT || a.type === K.BINARY_ACK) {
      const y = o + 1;
      for (; r.charAt(++o) !== "-" && o != r.length; )
        ;
      const w = r.substring(y, o);
      if (w != Number(w) || r.charAt(o) !== "-")
        throw new Error("Illegal attachments");
      a.attachments = Number(w);
    }
    if (r.charAt(o + 1) === "/") {
      const y = o + 1;
      for (; ++o && !(r.charAt(o) === "," || o === r.length); )
        ;
      a.nsp = r.substring(y, o);
    } else
      a.nsp = "/";
    const d = r.charAt(o + 1);
    if (d !== "" && Number(d) == d) {
      const y = o + 1;
      for (; ++o; ) {
        const w = r.charAt(o);
        if (w == null || Number(w) != w) {
          --o;
          break;
        }
        if (o === r.length)
          break;
      }
      a.id = Number(r.substring(y, o + 1));
    }
    if (r.charAt(++o)) {
      const y = this.tryParse(r.substr(o));
      if (dn.isPayloadValid(a.type, y))
        a.data = y;
      else
        throw new Error("invalid payload");
    }
    return a;
  }
  tryParse(r) {
    try {
      return JSON.parse(r, this.reviver);
    } catch {
      return !1;
    }
  }
  static isPayloadValid(r, o) {
    switch (r) {
      case K.CONNECT:
        return pr(o);
      case K.DISCONNECT:
        return o === void 0;
      case K.CONNECT_ERROR:
        return typeof o == "string" || pr(o);
      case K.EVENT:
      case K.BINARY_EVENT:
        return Array.isArray(o) && (typeof o[0] == "number" || typeof o[0] == "string" && Go.indexOf(o[0]) === -1);
      case K.ACK:
      case K.BINARY_ACK:
        return Array.isArray(o);
    }
  }
  /**
   * Deallocates a parser's resources
   */
  destroy() {
    this.reconstructor && (this.reconstructor.finishedReconstruction(), this.reconstructor = null);
  }
}
class qo {
  constructor(r) {
    this.packet = r, this.buffers = [], this.reconPack = r;
  }
  /**
   * Method to be called when binary data received from connection
   * after a BINARY_EVENT packet.
   *
   * @param {Buffer | ArrayBuffer} binData - the raw binary data received
   * @return {null | Object} returns null if more binary data is expected or
   *   a reconstructed packet object if all buffers have been received.
   */
  takeBinaryData(r) {
    if (this.buffers.push(r), this.buffers.length === this.reconPack.attachments) {
      const o = jo(this.reconPack, this.buffers);
      return this.finishedReconstruction(), o;
    }
    return null;
  }
  /**
   * Cleans up binary packet reconstruction variables.
   */
  finishedReconstruction() {
    this.reconPack = null, this.buffers = [];
  }
}
const Wo = /* @__PURE__ */ Object.freeze(/* @__PURE__ */ Object.defineProperty({
  __proto__: null,
  Decoder: dn,
  Encoder: Uo,
  get PacketType() {
    return K;
  },
  protocol: Vo
}, Symbol.toStringTag, { value: "Module" }));
function xe(u, r, o) {
  return u.on(r, o), function() {
    u.off(r, o);
  };
}
const Ko = Object.freeze({
  connect: 1,
  connect_error: 1,
  disconnect: 1,
  disconnecting: 1,
  // EventEmitter reserved events: https://nodejs.org/api/events.html#events_event_newlistener
  newListener: 1,
  removeListener: 1
});
class Rr extends se {
  /**
   * `Socket` constructor.
   */
  constructor(r, o, a) {
    super(), this.connected = !1, this.recovered = !1, this.receiveBuffer = [], this.sendBuffer = [], this._queue = [], this._queueSeq = 0, this.ids = 0, this.acks = {}, this.flags = {}, this.io = r, this.nsp = o, a && a.auth && (this.auth = a.auth), this._opts = Object.assign({}, a), this.io._autoConnect && this.open();
  }
  /**
   * Whether the socket is currently disconnected
   *
   * @example
   * const socket = io();
   *
   * socket.on("connect", () => {
   *   console.log(socket.disconnected); // false
   * });
   *
   * socket.on("disconnect", () => {
   *   console.log(socket.disconnected); // true
   * });
   */
  get disconnected() {
    return !this.connected;
  }
  /**
   * Subscribe to open, close and packet events
   *
   * @private
   */
  subEvents() {
    if (this.subs)
      return;
    const r = this.io;
    this.subs = [
      xe(r, "open", this.onopen.bind(this)),
      xe(r, "packet", this.onpacket.bind(this)),
      xe(r, "error", this.onerror.bind(this)),
      xe(r, "close", this.onclose.bind(this))
    ];
  }
  /**
   * Whether the Socket will try to reconnect when its Manager connects or reconnects.
   *
   * @example
   * const socket = io();
   *
   * console.log(socket.active); // true
   *
   * socket.on("disconnect", (reason) => {
   *   if (reason === "io server disconnect") {
   *     // the disconnection was initiated by the server, you need to manually reconnect
   *     console.log(socket.active); // false
   *   }
   *   // else the socket will automatically try to reconnect
   *   console.log(socket.active); // true
   * });
   */
  get active() {
    return !!this.subs;
  }
  /**
   * "Opens" the socket.
   *
   * @example
   * const socket = io({
   *   autoConnect: false
   * });
   *
   * socket.connect();
   */
  connect() {
    return this.connected ? this : (this.subEvents(), this.io._reconnecting || this.io.open(), this.io._readyState === "open" && this.onopen(), this);
  }
  /**
   * Alias for {@link connect()}.
   */
  open() {
    return this.connect();
  }
  /**
   * Sends a `message` event.
   *
   * This method mimics the WebSocket.send() method.
   *
   * @see https://developer.mozilla.org/en-US/docs/Web/API/WebSocket/send
   *
   * @example
   * socket.send("hello");
   *
   * // this is equivalent to
   * socket.emit("message", "hello");
   *
   * @return self
   */
  send(...r) {
    return r.unshift("message"), this.emit.apply(this, r), this;
  }
  /**
   * Override `emit`.
   * If the event is in `events`, it's emitted normally.
   *
   * @example
   * socket.emit("hello", "world");
   *
   * // all serializable datastructures are supported (no need to call JSON.stringify)
   * socket.emit("hello", 1, "2", { 3: ["4"], 5: Uint8Array.from([6]) });
   *
   * // with an acknowledgement from the server
   * socket.emit("hello", "world", (val) => {
   *   // ...
   * });
   *
   * @return self
   */
  emit(r, ...o) {
    var a, d, y;
    if (Ko.hasOwnProperty(r))
      throw new Error('"' + r.toString() + '" is a reserved event name');
    if (o.unshift(r), this._opts.retries && !this.flags.fromQueue && !this.flags.volatile)
      return this._addToQueue(o), this;
    const w = {
      type: K.EVENT,
      data: o
    };
    if (w.options = {}, w.options.compress = this.flags.compress !== !1, typeof o[o.length - 1] == "function") {
      const J = this.ids++, H = o.pop();
      this._registerAckCallback(J, H), w.id = J;
    }
    const P = (d = (a = this.io.engine) === null || a === void 0 ? void 0 : a.transport) === null || d === void 0 ? void 0 : d.writable, F = this.connected && !(!((y = this.io.engine) === null || y === void 0) && y._hasPingExpired());
    return this.flags.volatile && !P || (F ? (this.notifyOutgoingListeners(w), this.packet(w)) : this.sendBuffer.push(w)), this.flags = {}, this;
  }
  /**
   * @private
   */
  _registerAckCallback(r, o) {
    var a;
    const d = (a = this.flags.timeout) !== null && a !== void 0 ? a : this._opts.ackTimeout;
    if (d === void 0) {
      this.acks[r] = o;
      return;
    }
    const y = this.io.setTimeoutFn(() => {
      delete this.acks[r];
      for (let P = 0; P < this.sendBuffer.length; P++)
        this.sendBuffer[P].id === r && this.sendBuffer.splice(P, 1);
      o.call(this, new Error("operation has timed out"));
    }, d), w = (...P) => {
      this.io.clearTimeoutFn(y), o.apply(this, P);
    };
    w.withError = !0, this.acks[r] = w;
  }
  /**
   * Emits an event and waits for an acknowledgement
   *
   * @example
   * // without timeout
   * const response = await socket.emitWithAck("hello", "world");
   *
   * // with a specific timeout
   * try {
   *   const response = await socket.timeout(1000).emitWithAck("hello", "world");
   * } catch (err) {
   *   // the server did not acknowledge the event in the given delay
   * }
   *
   * @return a Promise that will be fulfilled when the server acknowledges the event
   */
  emitWithAck(r, ...o) {
    return new Promise((a, d) => {
      const y = (w, P) => w ? d(w) : a(P);
      y.withError = !0, o.push(y), this.emit(r, ...o);
    });
  }
  /**
   * Add the packet to the queue.
   * @param args
   * @private
   */
  _addToQueue(r) {
    let o;
    typeof r[r.length - 1] == "function" && (o = r.pop());
    const a = {
      id: this._queueSeq++,
      tryCount: 0,
      pending: !1,
      args: r,
      flags: Object.assign({ fromQueue: !0 }, this.flags)
    };
    r.push((d, ...y) => a !== this._queue[0] ? void 0 : (d !== null ? a.tryCount > this._opts.retries && (this._queue.shift(), o && o(d)) : (this._queue.shift(), o && o(null, ...y)), a.pending = !1, this._drainQueue())), this._queue.push(a), this._drainQueue();
  }
  /**
   * Send the first packet of the queue, and wait for an acknowledgement from the server.
   * @param force - whether to resend a packet that has not been acknowledged yet
   *
   * @private
   */
  _drainQueue(r = !1) {
    if (!this.connected || this._queue.length === 0)
      return;
    const o = this._queue[0];
    o.pending && !r || (o.pending = !0, o.tryCount++, this.flags = o.flags, this.emit.apply(this, o.args));
  }
  /**
   * Sends a packet.
   *
   * @param packet
   * @private
   */
  packet(r) {
    r.nsp = this.nsp, this.io._packet(r);
  }
  /**
   * Called upon engine `open`.
   *
   * @private
   */
  onopen() {
    typeof this.auth == "function" ? this.auth((r) => {
      this._sendConnectPacket(r);
    }) : this._sendConnectPacket(this.auth);
  }
  /**
   * Sends a CONNECT packet to initiate the Socket.IO session.
   *
   * @param data
   * @private
   */
  _sendConnectPacket(r) {
    this.packet({
      type: K.CONNECT,
      data: this._pid ? Object.assign({ pid: this._pid, offset: this._lastOffset }, r) : r
    });
  }
  /**
   * Called upon engine or manager `error`.
   *
   * @param err
   * @private
   */
  onerror(r) {
    this.connected || this.emitReserved("connect_error", r);
  }
  /**
   * Called upon engine `close`.
   *
   * @param reason
   * @param description
   * @private
   */
  onclose(r, o) {
    this.connected = !1, delete this.id, this.emitReserved("disconnect", r, o), this._clearAcks();
  }
  /**
   * Clears the acknowledgement handlers upon disconnection, since the client will never receive an acknowledgement from
   * the server.
   *
   * @private
   */
  _clearAcks() {
    Object.keys(this.acks).forEach((r) => {
      if (!this.sendBuffer.some((a) => String(a.id) === r)) {
        const a = this.acks[r];
        delete this.acks[r], a.withError && a.call(this, new Error("socket has been disconnected"));
      }
    });
  }
  /**
   * Called with socket packet.
   *
   * @param packet
   * @private
   */
  onpacket(r) {
    if (r.nsp === this.nsp)
      switch (r.type) {
        case K.CONNECT:
          r.data && r.data.sid ? this.onconnect(r.data.sid, r.data.pid) : this.emitReserved("connect_error", new Error("It seems you are trying to reach a Socket.IO server in v2.x with a v3.x client, but they are not compatible (more information here: https://socket.io/docs/v3/migrating-from-2-x-to-3-0/)"));
          break;
        case K.EVENT:
        case K.BINARY_EVENT:
          this.onevent(r);
          break;
        case K.ACK:
        case K.BINARY_ACK:
          this.onack(r);
          break;
        case K.DISCONNECT:
          this.ondisconnect();
          break;
        case K.CONNECT_ERROR:
          this.destroy();
          const a = new Error(r.data.message);
          a.data = r.data.data, this.emitReserved("connect_error", a);
          break;
      }
  }
  /**
   * Called upon a server event.
   *
   * @param packet
   * @private
   */
  onevent(r) {
    const o = r.data || [];
    r.id != null && o.push(this.ack(r.id)), this.connected ? this.emitEvent(o) : this.receiveBuffer.push(Object.freeze(o));
  }
  emitEvent(r) {
    if (this._anyListeners && this._anyListeners.length) {
      const o = this._anyListeners.slice();
      for (const a of o)
        a.apply(this, r);
    }
    super.emit.apply(this, r), this._pid && r.length && typeof r[r.length - 1] == "string" && (this._lastOffset = r[r.length - 1]);
  }
  /**
   * Produces an ack callback to emit with an event.
   *
   * @private
   */
  ack(r) {
    const o = this;
    let a = !1;
    return function(...d) {
      a || (a = !0, o.packet({
        type: K.ACK,
        id: r,
        data: d
      }));
    };
  }
  /**
   * Called upon a server acknowledgement.
   *
   * @param packet
   * @private
   */
  onack(r) {
    const o = this.acks[r.id];
    typeof o == "function" && (delete this.acks[r.id], o.withError && r.data.unshift(null), o.apply(this, r.data));
  }
  /**
   * Called upon server connect.
   *
   * @private
   */
  onconnect(r, o) {
    this.id = r, this.recovered = o && this._pid === o, this._pid = o, this.connected = !0, this.emitBuffered(), this.emitReserved("connect"), this._drainQueue(!0);
  }
  /**
   * Emit buffered events (received and emitted).
   *
   * @private
   */
  emitBuffered() {
    this.receiveBuffer.forEach((r) => this.emitEvent(r)), this.receiveBuffer = [], this.sendBuffer.forEach((r) => {
      this.notifyOutgoingListeners(r), this.packet(r);
    }), this.sendBuffer = [];
  }
  /**
   * Called upon server disconnect.
   *
   * @private
   */
  ondisconnect() {
    this.destroy(), this.onclose("io server disconnect");
  }
  /**
   * Called upon forced client/server side disconnections,
   * this method ensures the manager stops tracking us and
   * that reconnections don't get triggered for this.
   *
   * @private
   */
  destroy() {
    this.subs && (this.subs.forEach((r) => r()), this.subs = void 0), this.io._destroy(this);
  }
  /**
   * Disconnects the socket manually. In that case, the socket will not try to reconnect.
   *
   * If this is the last active Socket instance of the {@link Manager}, the low-level connection will be closed.
   *
   * @example
   * const socket = io();
   *
   * socket.on("disconnect", (reason) => {
   *   // console.log(reason); prints "io client disconnect"
   * });
   *
   * socket.disconnect();
   *
   * @return self
   */
  disconnect() {
    return this.connected && this.packet({ type: K.DISCONNECT }), this.destroy(), this.connected && this.onclose("io client disconnect"), this;
  }
  /**
   * Alias for {@link disconnect()}.
   *
   * @return self
   */
  close() {
    return this.disconnect();
  }
  /**
   * Sets the compress flag.
   *
   * @example
   * socket.compress(false).emit("hello");
   *
   * @param compress - if `true`, compresses the sending data
   * @return self
   */
  compress(r) {
    return this.flags.compress = r, this;
  }
  /**
   * Sets a modifier for a subsequent event emission that the event message will be dropped when this socket is not
   * ready to send messages.
   *
   * @example
   * socket.volatile.emit("hello"); // the server may or may not receive it
   *
   * @returns self
   */
  get volatile() {
    return this.flags.volatile = !0, this;
  }
  /**
   * Sets a modifier for a subsequent event emission that the callback will be called with an error when the
   * given number of milliseconds have elapsed without an acknowledgement from the server:
   *
   * @example
   * socket.timeout(5000).emit("my-event", (err) => {
   *   if (err) {
   *     // the server did not acknowledge the event in the given delay
   *   }
   * });
   *
   * @returns self
   */
  timeout(r) {
    return this.flags.timeout = r, this;
  }
  /**
   * Adds a listener that will be fired when any event is emitted. The event name is passed as the first argument to the
   * callback.
   *
   * @example
   * socket.onAny((event, ...args) => {
   *   console.log(`got ${event}`);
   * });
   *
   * @param listener
   */
  onAny(r) {
    return this._anyListeners = this._anyListeners || [], this._anyListeners.push(r), this;
  }
  /**
   * Adds a listener that will be fired when any event is emitted. The event name is passed as the first argument to the
   * callback. The listener is added to the beginning of the listeners array.
   *
   * @example
   * socket.prependAny((event, ...args) => {
   *   console.log(`got event ${event}`);
   * });
   *
   * @param listener
   */
  prependAny(r) {
    return this._anyListeners = this._anyListeners || [], this._anyListeners.unshift(r), this;
  }
  /**
   * Removes the listener that will be fired when any event is emitted.
   *
   * @example
   * const catchAllListener = (event, ...args) => {
   *   console.log(`got event ${event}`);
   * }
   *
   * socket.onAny(catchAllListener);
   *
   * // remove a specific listener
   * socket.offAny(catchAllListener);
   *
   * // or remove all listeners
   * socket.offAny();
   *
   * @param listener
   */
  offAny(r) {
    if (!this._anyListeners)
      return this;
    if (r) {
      const o = this._anyListeners;
      for (let a = 0; a < o.length; a++)
        if (r === o[a])
          return o.splice(a, 1), this;
    } else
      this._anyListeners = [];
    return this;
  }
  /**
   * Returns an array of listeners that are listening for any event that is specified. This array can be manipulated,
   * e.g. to remove listeners.
   */
  listenersAny() {
    return this._anyListeners || [];
  }
  /**
   * Adds a listener that will be fired when any event is emitted. The event name is passed as the first argument to the
   * callback.
   *
   * Note: acknowledgements sent to the server are not included.
   *
   * @example
   * socket.onAnyOutgoing((event, ...args) => {
   *   console.log(`sent event ${event}`);
   * });
   *
   * @param listener
   */
  onAnyOutgoing(r) {
    return this._anyOutgoingListeners = this._anyOutgoingListeners || [], this._anyOutgoingListeners.push(r), this;
  }
  /**
   * Adds a listener that will be fired when any event is emitted. The event name is passed as the first argument to the
   * callback. The listener is added to the beginning of the listeners array.
   *
   * Note: acknowledgements sent to the server are not included.
   *
   * @example
   * socket.prependAnyOutgoing((event, ...args) => {
   *   console.log(`sent event ${event}`);
   * });
   *
   * @param listener
   */
  prependAnyOutgoing(r) {
    return this._anyOutgoingListeners = this._anyOutgoingListeners || [], this._anyOutgoingListeners.unshift(r), this;
  }
  /**
   * Removes the listener that will be fired when any event is emitted.
   *
   * @example
   * const catchAllListener = (event, ...args) => {
   *   console.log(`sent event ${event}`);
   * }
   *
   * socket.onAnyOutgoing(catchAllListener);
   *
   * // remove a specific listener
   * socket.offAnyOutgoing(catchAllListener);
   *
   * // or remove all listeners
   * socket.offAnyOutgoing();
   *
   * @param [listener] - the catch-all listener (optional)
   */
  offAnyOutgoing(r) {
    if (!this._anyOutgoingListeners)
      return this;
    if (r) {
      const o = this._anyOutgoingListeners;
      for (let a = 0; a < o.length; a++)
        if (r === o[a])
          return o.splice(a, 1), this;
    } else
      this._anyOutgoingListeners = [];
    return this;
  }
  /**
   * Returns an array of listeners that are listening for any event that is specified. This array can be manipulated,
   * e.g. to remove listeners.
   */
  listenersAnyOutgoing() {
    return this._anyOutgoingListeners || [];
  }
  /**
   * Notify the listeners for each packet sent
   *
   * @param packet
   *
   * @private
   */
  notifyOutgoingListeners(r) {
    if (this._anyOutgoingListeners && this._anyOutgoingListeners.length) {
      const o = this._anyOutgoingListeners.slice();
      for (const a of o)
        a.apply(this, r.data);
    }
  }
}
function Ge(u) {
  u = u || {}, this.ms = u.min || 100, this.max = u.max || 1e4, this.factor = u.factor || 2, this.jitter = u.jitter > 0 && u.jitter <= 1 ? u.jitter : 0, this.attempts = 0;
}
Ge.prototype.duration = function() {
  var u = this.ms * Math.pow(this.factor, this.attempts++);
  if (this.jitter) {
    var r = Math.random(), o = Math.floor(r * this.jitter * u);
    u = (Math.floor(r * 10) & 1) == 0 ? u - o : u + o;
  }
  return Math.min(u, this.max) | 0;
};
Ge.prototype.reset = function() {
  this.attempts = 0;
};
Ge.prototype.setMin = function(u) {
  this.ms = u;
};
Ge.prototype.setMax = function(u) {
  this.max = u;
};
Ge.prototype.setJitter = function(u) {
  this.jitter = u;
};
class un extends se {
  constructor(r, o) {
    var a;
    super(), this.nsps = {}, this.subs = [], r && typeof r == "object" && (o = r, r = void 0), o = o || {}, o.path = o.path || "/socket.io", this.opts = o, Ot(this, o), this.reconnection(o.reconnection !== !1), this.reconnectionAttempts(o.reconnectionAttempts || 1 / 0), this.reconnectionDelay(o.reconnectionDelay || 1e3), this.reconnectionDelayMax(o.reconnectionDelayMax || 5e3), this.randomizationFactor((a = o.randomizationFactor) !== null && a !== void 0 ? a : 0.5), this.backoff = new Ge({
      min: this.reconnectionDelay(),
      max: this.reconnectionDelayMax(),
      jitter: this.randomizationFactor()
    }), this.timeout(o.timeout == null ? 2e4 : o.timeout), this._readyState = "closed", this.uri = r;
    const d = o.parser || Wo;
    this.encoder = new d.Encoder(), this.decoder = new d.Decoder(), this._autoConnect = o.autoConnect !== !1, this._autoConnect && this.open();
  }
  reconnection(r) {
    return arguments.length ? (this._reconnection = !!r, r || (this.skipReconnect = !0), this) : this._reconnection;
  }
  reconnectionAttempts(r) {
    return r === void 0 ? this._reconnectionAttempts : (this._reconnectionAttempts = r, this);
  }
  reconnectionDelay(r) {
    var o;
    return r === void 0 ? this._reconnectionDelay : (this._reconnectionDelay = r, (o = this.backoff) === null || o === void 0 || o.setMin(r), this);
  }
  randomizationFactor(r) {
    var o;
    return r === void 0 ? this._randomizationFactor : (this._randomizationFactor = r, (o = this.backoff) === null || o === void 0 || o.setJitter(r), this);
  }
  reconnectionDelayMax(r) {
    var o;
    return r === void 0 ? this._reconnectionDelayMax : (this._reconnectionDelayMax = r, (o = this.backoff) === null || o === void 0 || o.setMax(r), this);
  }
  timeout(r) {
    return arguments.length ? (this._timeout = r, this) : this._timeout;
  }
  /**
   * Starts trying to reconnect if reconnection is enabled and we have not
   * started reconnecting yet
   *
   * @private
   */
  maybeReconnectOnOpen() {
    !this._reconnecting && this._reconnection && this.backoff.attempts === 0 && this.reconnect();
  }
  /**
   * Sets the current transport `socket`.
   *
   * @param {Function} fn - optional, callback
   * @return self
   * @public
   */
  open(r) {
    if (~this._readyState.indexOf("open"))
      return this;
    this.engine = new Bo(this.uri, this.opts);
    const o = this.engine, a = this;
    this._readyState = "opening", this.skipReconnect = !1;
    const d = xe(o, "open", function() {
      a.onopen(), r && r();
    }), y = (P) => {
      this.cleanup(), this._readyState = "closed", this.emitReserved("error", P), r ? r(P) : this.maybeReconnectOnOpen();
    }, w = xe(o, "error", y);
    if (this._timeout !== !1) {
      const P = this._timeout, F = this.setTimeoutFn(() => {
        d(), y(new Error("timeout")), o.close();
      }, P);
      this.opts.autoUnref && F.unref(), this.subs.push(() => {
        this.clearTimeoutFn(F);
      });
    }
    return this.subs.push(d), this.subs.push(w), this;
  }
  /**
   * Alias for open()
   *
   * @return self
   * @public
   */
  connect(r) {
    return this.open(r);
  }
  /**
   * Called upon transport open.
   *
   * @private
   */
  onopen() {
    this.cleanup(), this._readyState = "open", this.emitReserved("open");
    const r = this.engine;
    this.subs.push(
      xe(r, "ping", this.onping.bind(this)),
      xe(r, "data", this.ondata.bind(this)),
      xe(r, "error", this.onerror.bind(this)),
      xe(r, "close", this.onclose.bind(this)),
      // @ts-ignore
      xe(this.decoder, "decoded", this.ondecoded.bind(this))
    );
  }
  /**
   * Called upon a ping.
   *
   * @private
   */
  onping() {
    this.emitReserved("ping");
  }
  /**
   * Called with data.
   *
   * @private
   */
  ondata(r) {
    try {
      this.decoder.add(r);
    } catch (o) {
      this.onclose("parse error", o);
    }
  }
  /**
   * Called when parser fully decodes a packet.
   *
   * @private
   */
  ondecoded(r) {
    St(() => {
      this.emitReserved("packet", r);
    }, this.setTimeoutFn);
  }
  /**
   * Called upon socket error.
   *
   * @private
   */
  onerror(r) {
    this.emitReserved("error", r);
  }
  /**
   * Creates a new socket for the given `nsp`.
   *
   * @return {Socket}
   * @public
   */
  socket(r, o) {
    let a = this.nsps[r];
    return a ? this._autoConnect && !a.active && a.connect() : (a = new Rr(this, r, o), this.nsps[r] = a), a;
  }
  /**
   * Called upon a socket close.
   *
   * @param socket
   * @private
   */
  _destroy(r) {
    const o = Object.keys(this.nsps);
    for (const a of o)
      if (this.nsps[a].active)
        return;
    this._close();
  }
  /**
   * Writes a packet.
   *
   * @param packet
   * @private
   */
  _packet(r) {
    const o = this.encoder.encode(r);
    for (let a = 0; a < o.length; a++)
      this.engine.write(o[a], r.options);
  }
  /**
   * Clean up transport subscriptions and packet buffer.
   *
   * @private
   */
  cleanup() {
    this.subs.forEach((r) => r()), this.subs.length = 0, this.decoder.destroy();
  }
  /**
   * Close the current socket.
   *
   * @private
   */
  _close() {
    this.skipReconnect = !0, this._reconnecting = !1, this.onclose("forced close");
  }
  /**
   * Alias for close()
   *
   * @private
   */
  disconnect() {
    return this._close();
  }
  /**
   * Called when:
   *
   * - the low-level engine is closed
   * - the parser encountered a badly formatted packet
   * - all sockets are disconnected
   *
   * @private
   */
  onclose(r, o) {
    var a;
    this.cleanup(), (a = this.engine) === null || a === void 0 || a.close(), this.backoff.reset(), this._readyState = "closed", this.emitReserved("close", r, o), this._reconnection && !this.skipReconnect && this.reconnect();
  }
  /**
   * Attempt a reconnection.
   *
   * @private
   */
  reconnect() {
    if (this._reconnecting || this.skipReconnect)
      return this;
    const r = this;
    if (this.backoff.attempts >= this._reconnectionAttempts)
      this.backoff.reset(), this.emitReserved("reconnect_failed"), this._reconnecting = !1;
    else {
      const o = this.backoff.duration();
      this._reconnecting = !0;
      const a = this.setTimeoutFn(() => {
        r.skipReconnect || (this.emitReserved("reconnect_attempt", r.backoff.attempts), !r.skipReconnect && r.open((d) => {
          d ? (r._reconnecting = !1, r.reconnect(), this.emitReserved("reconnect_error", d)) : r.onreconnect();
        }));
      }, o);
      this.opts.autoUnref && a.unref(), this.subs.push(() => {
        this.clearTimeoutFn(a);
      });
    }
  }
  /**
   * Called upon successful reconnect.
   *
   * @private
   */
  onreconnect() {
    const r = this.backoff.attempts;
    this._reconnecting = !1, this.backoff.reset(), this.emitReserved("reconnect", r);
  }
}
const tt = {};
function Tt(u, r) {
  typeof u == "object" && (r = u, u = void 0), r = r || {};
  const o = Lo(u, r.path || "/socket.io"), a = o.source, d = o.id, y = o.path, w = tt[d] && y in tt[d].nsps, P = r.forceNew || r["force new connection"] || r.multiplex === !1 || w;
  let F;
  return P ? F = new un(a, r) : (tt[d] || (tt[d] = new un(a, r)), F = tt[d]), o.query && !r.query && (r.query = o.queryKey), F.socket(o.path, r);
}
Object.assign(Tt, {
  Manager: un,
  Socket: Rr,
  io: Tt,
  connect: Tt
});
class Zo extends Error {
  code;
  constructor(r, o) {
    super(o), this.code = r, this.message = o;
  }
}
let ye;
class Ho extends $i.EventEmitter {
  logger;
  constructor(r = console) {
    super(), this.logger = r;
  }
  connect(r, o) {
    const a = this.logger;
    return new Promise((d, y) => {
      ye = Tt(r, {
        query: { token: o.token }
      }), ye.on("connect_error", (w) => {
        a.error(`socket.io connect error, id: ${ye.id}, err: ${w.message}`), y(new Zo("connectError", w.message));
      }), ye.on("connect", () => {
        a.info(`socket.io connected, id: ${ye.id}`);
      }), ye.on("disconnect", () => {
        a.warn(`socket.io disconnected, id: ${ye.id}`);
      }), ye.on("signal", (w) => {
        this.emit("message", w);
      }), ye.io.on("reconnect", (w) => {
        a.info(`socket.io reconnected, attempt: ${w}`);
      }), ye.io.on("reconnect_attempt", (w) => {
        a.warn(`socket.io reconnect attempt, attempt: ${w}`), this.emit("reconnectAttempt");
      }), ye.io.on("reconnect_error", (w) => {
        a.error(`socket.io reconnect error, err: ${w.message}`);
      }), ye.io.on("reconnect_failed", () => {
        a.error("socket.io reconnect failed"), this.emit("reconnectFailed");
      });
    });
  }
  close() {
    return new Promise((r) => {
      ye.close(), r();
    });
  }
}
const dr = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAANgAAADYCAMAAAC+/t3fAAAABGdBTUEAALGPC/xhBQAAAAFzUkdCAK7OHOkAAAMAUExURUdwTDLI/zzH/TLI/z7P/TLI/zHH/jLH/zLI/zPH/7u9vDLH/+zm4TPH/9unoDPI/zHI/2CXpdvc3uHi4+/r57/Byfnz7NnX1VFFRTLI/zLH/k08OFVDPjPF+iMiKfvcvCoiITspIhkUE005Mkk0LFZIRC4cFUcwJjIlITIoKSIZFiYfHSslJxUNC+bHtkEwKPjdyB0RDB4eJzomHeHAr0A1NPz69EIsI+jKujotKvPPtExBP8mhjFQ/OEY4NT4xMCQlMO7Do8iVfDAhGsyZfPrYuNiqkNuwligqNWJSSx8cIFtNSSswPvDLr928q/fZxGhYUe/HqhoYHem/oevJs2xeV/nh0MOjm1g6L82eguPEs+i6mPnGsEFLXHRlXT5EUvi7pzXC9M2Rcvrn19i3qcqomfXUueu8rzI3RVE2LCcWDzc+TkM8PzgiGDbA78+snNekh73Ez2Q/M/nKtwwIBktLUPns3922ntGmjX1tZfjBqezMuenDrNmzoPm3oPW/rzMsL8WbiO3QwOa0kfbOq8GIcfnPveOtivXUwvnTruy/msKenElTYuC6pDe86Tq44dGwpHRSSrSQhTuz277M3/qxmu63qWZIP7+Bab6WibaeoOqlljUyN+rNvkOYstiQhEKPqfPEt8CQez6fwNiFejqnzXNDMEB7kZFYRU1aaH1bUtN6dbR6Y+2tnrqak1VVV9mxsYd3bqpzWfTJoeG5sNeceT2v045qYaJ8bNaVbeGkfNmci4hiWMyusMymp7CEb7CJfUCGoHlKP55fQOidjdWMX55mU5hzauq0n05ibaxqSr6qqUdxg8iTlvjz6qODecF+g4ZSOz5lfd9ZPsd2X8ZFLcWLj1JtcsNrV8u3sVdmXkmqxG92a1QwI9SbnMNURbh1d9+Latt7WN5pRuWVePakh8qGhamVl0wnGe1qW1eMlN/Z2GU1Iqi0vlmjspWOkI9KL/V3Z6ZqaFV8h1Z8a2yDeouCgeuSh9DLyM1jPpmkqvWIcZwvInaxuoV6iUdwTIaiDnQAAAEAdFJOUwCmMHAQxIDv3yD9YPxA/VCQ/ms+nre7FlD//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////wCfCrf8AABCMklEQVR42tScfVSTZ7b2j1Vbte3bvn9qUk4e8v1BI4SsNIYkaDxKCGpEKVELtI5ogKS2KVGp2Al1UFehLYlrJqCpWqwIlELhrSVtURAdULRlVKx2zlDrR61nVY8eu5ZLO+vMeq99B3C6VrWPHex0tqAUwcmPa+/r3ve+72f+7b7GuImPPfzgmDHjx0+Y8NDkWEyYMH78mMcffPjRB/7tXzLGPTr28fETGMqUKZN/ECP/+dD4x8c+Ou5fCOqBsWOAxDfGjxn76L8A1KNjxz/EROEfTLuxv+bMHPfwGAb182LCmMfG/TqpINXPhBqpvTEP/9rYHgXV6MSYx35FZvEgLyr+OTnxVyLWaFLFcnL8w//0yvoxsbByPfH85l07d+7ctvv48d3bdn74xhNTEM89/2HsU8eP7t+588Pnn8Nn7ygbqu1XhsWodu4/WplT2dDg95vyciqP79/15htvbN5Gn8wrKnIX4a8AtwOfvTPbhAcn/sqw3ti1Y/fhSr/Jo9d7TCaPRw+Q47sRDTlFGRnuDHcR2PAHfXb/rs3PP8ED7VeBtf9Ui18qNRGTNeIx6S2RiLsINHmeSFpaBkVaalwqIi3DnXf86I5db9wF7RdPyLE/VlvA2rn/sN8kEIstAgEjs1rwHgBLXAa4UlMz0tJSk5KSMtOTkoiM6bZj111Ue/if74SEtbsBWCwser3eIvDorR6jNZCWlpYe0QdIJoaVmcSg3JSVeXk5qMG7qPbLLWwTx/w41i5gCc1mMwMTIgR6PVVaQKlJS820WjVxcalxMSxkZwTigY5Ey6s8vmPzc3cim4J17Z+Yhc9t3oEkJKkoBBaB0GG32016j0WvBFhckjUALoaVFokEkJVDATzUWsPunXcUbcpDY38Jue6YhS1CYA2DCUwWi8melevEn8qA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";
var rt = { exports: {} }, Jo = rt.exports, gr;
function Qo() {
  return gr || (gr = 1, function(u, r) {
    (function(o, a) {
      u.exports = a();
    })(Jo, function() {
      function o(t, e) {
        var n = Object.keys(t);
        if (Object.getOwnPropertySymbols) {
          var i = Object.getOwnPropertySymbols(t);
          e && (i = i.filter(function(s) {
            return Object.getOwnPropertyDescriptor(t, s).enumerable;
          })), n.push.apply(n, i);
        }
        return n;
      }
      function a(t) {
        for (var e = 1; e < arguments.length; e++) {
          var n = arguments[e] != null ? arguments[e] : {};
          e % 2 ? o(Object(n), !0).forEach(function(i) {
            F(t, i, n[i]);
          }) : Object.getOwnPropertyDescriptors ? Object.defineProperties(t, Object.getOwnPropertyDescriptors(n)) : o(Object(n)).forEach(function(i) {
            Object.defineProperty(t, i, Object.getOwnPropertyDescriptor(n, i));
          });
        }
        return t;
      }
      function d(t) {
        return d = typeof Symbol == "function" && typeof Symbol.iterator == "symbol" ? function(e) {
          return typeof e;
        } : function(e) {
          return e && typeof Symbol == "function" && e.constructor === Symbol && e !== Symbol.prototype ? "symbol" : typeof e;
        }, d(t);
      }
      function y(t, e) {
        if (!(t instanceof e)) throw new TypeError("Cannot call a class as a function");
      }
      function w(t, e) {
        for (var n = 0; n < e.length; n++) {
          var i = e[n];
          i.enumerable = i.enumerable || !1, i.configurable = !0, "value" in i && (i.writable = !0), Object.defineProperty(t, ie(i.key), i);
        }
      }
      function P(t, e, n) {
        return e && w(t.prototype, e), Object.defineProperty(t, "prototype", { writable: !1 }), t;
      }
      function F(t, e, n) {
        return (e = ie(e)) in t ? Object.defineProperty(t, e, { value: n, enumerable: !0, configurable: !0, writable: !0 }) : t[e] = n, t;
      }
      function q(t, e) {
        if (typeof e != "function" && e !== null) throw new TypeError("Super expression must either be null or a function");
        t.prototype = Object.create(e && e.prototype, { constructor: { value: t, writable: !0, configurable: !0 } }), Object.defineProperty(t, "prototype", { writable: !1 }), e && H(t, e);
      }
      function J(t) {
        return J = Object.setPrototypeOf ? Object.getPrototypeOf.bind() : function(e) {
          return e.__proto__ || Object.getPrototypeOf(e);
        }, J(t);
      }
      function H(t, e) {
        return H = Object.setPrototypeOf ? Object.setPrototypeOf.bind() : function(n, i) {
          return n.__proto__ = i, n;
        }, H(t, e);
      }
      function _(t) {
        if (t === void 0) throw new ReferenceError("this hasn't been initialised - super() hasn't been called");
        return t;
      }
      function ne(t) {
        var e = function() {
          if (typeof Reflect > "u" || !Reflect.construct || Reflect.construct.sham) return !1;
          if (typeof Proxy == "function") return !0;
          try {
            return Boolean.prototype.valueOf.call(Reflect.construct(Boolean, [], function() {
            })), !0;
          } catch {
            return !1;
          }
        }();
        return function() {
          var n, i = J(t);
          if (e) {
            var s = J(this).constructor;
            n = Reflect.construct(i, arguments, s);
          } else n = i.apply(this, arguments);
          return function(c, l) {
            if (l && (typeof l == "object" || typeof l == "function")) return l;
            if (l !== void 0) throw new TypeError("Derived constructors may only return object or undefined");
            return _(c);
          }(this, n);
        };
      }
      function re() {
        return re = typeof Reflect < "u" && Reflect.get ? Reflect.get.bind() : function(t, e, n) {
          var i = function(c, l) {
            for (; !Object.prototype.hasOwnProperty.call(c, l) && (c = J(c)) !== null; ) ;
            return c;
          }(t, e);
          if (i) {
            var s = Object.getOwnPropertyDescriptor(i, e);
            return s.get ? s.get.call(arguments.length < 3 ? t : n) : s.value;
          }
        }, re.apply(this, arguments);
      }
      function ie(t) {
        var e = function(n, i) {
          if (typeof n != "object" || n === null) return n;
          var s = n[Symbol.toPrimitive];
          if (s !== void 0) {
            var c = s.call(n, i);
            if (typeof c != "object") return c;
            throw new TypeError("@@toPrimitive must return a primitive value.");
          }
          return String(n);
        }(t, "string");
        return typeof e == "symbol" ? e : e + "";
      }
      var X = function(t) {
        return !(!t || !t.Window) && t instanceof t.Window;
      }, de = void 0, pe = void 0;
      function ge(t) {
        de = t;
        var e = t.document.createTextNode("");
        e.ownerDocument !== t.document && typeof t.wrap == "function" && t.wrap(e) === e && (t = t.wrap(t)), pe = t;
      }
      function S(t) {
        return X(t) ? t : (t.ownerDocument || t).defaultView || pe.window;
      }
      typeof window < "u" && window && ge(window);
      var T = function(t) {
        return !!t && d(t) === "object";
      }, M = function(t) {
        return typeof t == "function";
      }, v = { window: function(t) {
        return t === pe || X(t);
      }, docFrag: function(t) {
        return T(t) && t.nodeType === 11;
      }, object: T, func: M, number: function(t) {
        return typeof t == "number";
      }, bool: function(t) {
        return typeof t == "boolean";
      }, string: function(t) {
        return typeof t == "string";
      }, element: function(t) {
        if (!t || d(t) !== "object") return !1;
        var e = S(t) || pe;
        return /object|function/.test(typeof Element > "u" ? "undefined" : d(Element)) ? t instanceof Element || t instanceof e.Element : t.nodeType === 1 && typeof t.nodeName == "string";
      }, plainObject: function(t) {
        return T(t) && !!t.constructor && /function Object\b/.test(t.constructor.toString());
      }, array: function(t) {
        return T(t) && t.length !== void 0 && M(t.splice);
      } };
      function N(t) {
        var e = t.interaction;
        if (e.prepared.name === "drag") {
          var n = e.prepared.axis;
          n === "x" ? (e.coords.cur.page.y = e.coords.start.page.y, e.coords.cur.client.y = e.coords.start.client.y, e.coords.velocity.client.y = 0, e.coords.velocity.page.y = 0) : n === "y" && (e.coords.cur.page.x = e.coords.start.page.x, e.coords.cur.client.x = e.coords.start.client.x, e.coords.velocity.client.x = 0, e.coords.velocity.page.x = 0);
        }
      }
      function Z(t) {
        var e = t.iEvent, n = t.interaction;
        if (n.prepared.name === "drag") {
          var i = n.prepared.axis;
          if (i === "x" || i === "y") {
            var s = i === "x" ? "y" : "x";
            e.page[s] = n.coords.start.page[s], e.client[s] = n.coords.start.client[s], e.delta[s] = 0;
          }
        }
      }
      var G = { id: "actions/drag", install: function(t) {
        var e = t.actions, n = t.Interactable, i = t.defaults;
        n.prototype.draggable = G.draggable, e.map.drag = G, e.methodDict.drag = "draggable", i.actions.drag = G.defaults;
      }, listeners: { "interactions:before-action-move": N, "interactions:action-resume": N, "interactions:action-move": Z, "auto-start:check": function(t) {
        var e = t.interaction, n = t.interactable, i = t.buttons, s = n.options.drag;
        if (s && s.enabled && (!e.pointerIsDown || !/mouse|pointer/.test(e.pointerType) || (i & n.options.drag.mouseButtons) != 0)) return t.action = { name: "drag", axis: s.lockAxis === "start" ? s.startAxis : s.lockAxis }, !1;
      } }, draggable: function(t) {
        return v.object(t) ? (this.options.drag.enabled = t.enabled !== !1, this.setPerAction("drag", t), this.setOnEvents("drag", t), /^(xy|x|y|start)$/.test(t.lockAxis) && (this.options.drag.lockAxis = t.lockAxis), /^(xy|x|y)$/.test(t.startAxis) && (this.options.drag.startAxis = t.startAxis), this) : v.bool(t) ? (this.options.drag.enabled = t, this) : this.options.drag;
      }, beforeMove: N, move: Z, defaults: { startAxis: "xy", lockAxis: "xy" }, getCursor: function() {
        return "move";
      }, filterEventType: function(t) {
        return t.search("drag") === 0;
      } }, ae = G, oe = { init: function(t) {
        var e = t;
        oe.document = e.document, oe.DocumentFragment = e.DocumentFragment || ve, oe.SVGElement = e.SVGElement || ve, oe.SVGSVGElement = e.SVGSVGElement || ve, oe.SVGElementInstance = e.SVGElementInstance || ve, oe.Element = e.Element || ve, oe.HTMLElement = e.HTMLElement || oe.Element, oe.Event = e.Event, oe.Touch = e.Touch || ve, oe.PointerEvent = e.PointerEvent || e.MSPointerEvent;
      }, document: null, DocumentFragment: null, SVGElement: null, SVGSVGElement: null, SVGElementInstance: null, Element: null, HTMLElement: null, Event: null, Touch: null, PointerEvent: null };
      function ve() {
      }
      var ee = oe, ue = { init: function(t) {
        var e = ee.Element, n = t.navigator || {};
        ue.supportsTouch = "ontouchstart" in t || v.func(t.DocumentTouch) && ee.document instanceof t.DocumentTouch, ue.supportsPointerEvent = n.pointerEnabled !== !1 && !!ee.PointerEvent, ue.isIOS = /iP(hone|od|ad)/.test(n.platform), ue.isIOS7 = /iP(hone|od|ad)/.test(n.platform) && /OS 7[^\d]/.test(n.appVersion), ue.isIe9 = /MSIE 9/.test(n.userAgent), ue.isOperaMobile = n.appName === "Opera" && ue.supportsTouch && /Presto/.test(n.userAgent), ue.prefixedMatchesSelector = "matches" in e.prototype ? "matches" : "webkitMatchesSelector" in e.prototype ? "webkitMatchesSelector" : "mozMatchesSelector" in e.prototype ? "mozMatchesSelector" : "oMatchesSelector" in e.prototype ? "oMatchesSelector" : "msMatchesSelector", ue.pEventTypes = ue.supportsPointerEvent ? ee.PointerEvent === t.MSPointerEvent ? { up: "MSPointerUp", down: "MSPointerDown", over: "mouseover", out: "mouseout", move: "MSPointerMove", cancel: "MSPointerCancel" } : { up: "pointerup", down: "pointerdown", over: "pointerover", out: "pointerout", move: "pointermove", cancel: "pointercancel" } : null, ue.wheelEvent = ee.document && "onmousewheel" in ee.document ? "mousewheel" : "wheel";
      }, supportsTouch: null, supportsPointerEvent: null, isIOS7: null, isIOS: null, isIe9: null, isOperaMobile: null, prefixedMatchesSelector: null, pEventTypes: null, wheelEvent: null }, x = ue;
      function k(t, e) {
        if (t.contains) return t.contains(e);
        for (; e; ) {
          if (e === t) return !0;
          e = e.parentNode;
        }
        return !1;
      }
      function I(t, e) {
        for (; v.element(t); ) {
          if (D(t, e)) return t;
          t = Y(t);
        }
        return null;
      }
      function Y(t) {
        var e = t.parentNode;
        if (v.docFrag(e)) {
          for (; (e = e.host) && v.docFrag(e); ) ;
          return e;
        }
        return e;
      }
      function D(t, e) {
        return pe !== de && (e = e.replace(/\/deep\//g, " ")), t[x.prefixedMatchesSelector](e);
      }
      var Q = function(t) {
        return t.parentNode || t.host;
      };
      function te(t, e) {
        for (var n, i = [], s = t; (n = Q(s)) && s !== e && n !== s.ownerDocument; ) i.unshift(s), s = n;
        return i;
      }
      function ce(t, e, n) {
        for (; v.element(t); ) {
          if (D(t, e)) return !0;
          if ((t = Y(t)) === n) return D(t, e);
        }
        return !1;
      }
      function le(t) {
        return t.correspondingUseElement || t;
      }
      function Ee(t) {
        var e = t instanceof ee.SVGElement ? t.getBoundingClientRect() : t.getClientRects()[0];
        return e && { left: e.left, right: e.right, top: e.top, bottom: e.bottom, width: e.width || e.right - e.left, height: e.height || e.bottom - e.top };
      }
      function Oe(t) {
        var e, n = Ee(t);
        if (!x.isIOS7 && n) {
          var i = { x: (e = (e = S(t)) || pe).scrollX || e.document.documentElement.scrollLeft, y: e.scrollY || e.document.documentElement.scrollTop };
          n.left += i.x, n.right += i.x, n.top += i.y, n.bottom += i.y;
        }
        return n;
      }
      function ke(t) {
        for (var e = []; t; ) e.push(t), t = Y(t);
        return e;
      }
      function gn(t) {
        return !!v.string(t) && (ee.document.querySelector(t), !0);
      }
      function L(t, e) {
        for (var n in e) t[n] = e[n];
        return t;
      }
      function vn(t, e, n) {
        return t === "parent" ? Y(n) : t === "self" ? e.getRect(n) : I(n, t);
      }
      function Ve(t, e, n, i) {
        var s = t;
        return v.string(s) ? s = vn(s, e, n) : v.func(s) && (s = s.apply(void 0, i)), v.element(s) && (s = Oe(s)), s;
      }
      function it(t) {
        return t && { x: "x" in t ? t.x : t.left, y: "y" in t ? t.y : t.top };
      }
      function Mt(t) {
        return !t || "x" in t && "y" in t || ((t = L({}, t)).x = t.left || 0, t.y = t.top || 0, t.width = t.width || (t.right || 0) - t.x, t.height = t.height || (t.bottom || 0) - t.y), t;
      }
      function ot(t, e, n) {
        t.left && (e.left += n.x), t.right && (e.right += n.x), t.top && (e.top += n.y), t.bottom && (e.bottom += n.y), e.width = e.right - e.left, e.height = e.bottom - e.top;
      }
      function Ue(t, e, n) {
        var i = n && t.options[n];
        return it(Ve(i && i.origin || t.options.origin, t, e, [t && e])) || { x: 0, y: 0 };
      }
      function _e(t, e) {
        var n = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : function(h) {
          return !0;
        }, i = arguments.length > 3 ? arguments[3] : void 0;
        if (i = i || {}, v.string(t) && t.search(" ") !== -1 && (t = mn(t)), v.array(t)) return t.forEach(function(h) {
          return _e(h, e, n, i);
        }), i;
        if (v.object(t) && (e = t, t = ""), v.func(e) && n(t)) i[t] = i[t] || [], i[t].push(e);
        else if (v.array(e)) for (var s = 0, c = e; s < c.length; s++) {
          var l = c[s];
          _e(t, l, n, i);
        }
        else if (v.object(e)) for (var f in e)
          _e(mn(f).map(function(h) {
            return "".concat(t).concat(h);
          }), e[f], n, i);
        return i;
      }
      function mn(t) {
        return t.trim().split(/ +/);
      }
      var qe = function(t, e) {
        return Math.sqrt(t * t + e * e);
      }, Dr = ["webkit", "moz"];
      function st(t, e) {
        t.__set || (t.__set = {});
        var n = function(s) {
          if (Dr.some(function(c) {
            return s.indexOf(c) === 0;
          })) return 1;
          typeof t[s] != "function" && s !== "__set" && Object.defineProperty(t, s, { get: function() {
            return s in t.__set ? t.__set[s] : t.__set[s] = e[s];
          }, set: function(c) {
            t.__set[s] = c;
          }, configurable: !0 });
        };
        for (var i in e) n(i);
        return t;
      }
      function at(t, e) {
        t.page = t.page || {}, t.page.x = e.page.x, t.page.y = e.page.y, t.client = t.client || {}, t.client.x = e.client.x, t.client.y = e.client.y, t.timeStamp = e.timeStamp;
      }
      function yn(t) {
        t.page.x = 0, t.page.y = 0, t.client.x = 0, t.client.y = 0;
      }
      function bn(t) {
        return t instanceof ee.Event || t instanceof ee.Touch;
      }
      function ct(t, e, n) {
        return t = t || "page", (n = n || {}).x = e[t + "X"], n.y = e[t + "Y"], n;
      }
      function wn(t, e) {
        return e = e || { x: 0, y: 0 }, x.isOperaMobile && bn(t) ? (ct("screen", t, e), e.x += window.scrollX, e.y += window.scrollY) : ct("page", t, e), e;
      }
      function We(t) {
        return v.number(t.pointerId) ? t.pointerId : t.identifier;
      }
      function Br(t, e, n) {
        var i = e.length > 1 ? xn(e) : e[0];
        wn(i, t.page), function(s, c) {
          c = c || {}, x.isOperaMobile && bn(s) ? ct("screen", s, c) : ct("client", s, c);
        }(i, t.client), t.timeStamp = n;
      }
      function It(t) {
        var e = [];
        return v.array(t) ? (e[0] = t[0], e[1] = t[1]) : t.type === "touchend" ? t.touches.length === 1 ? (e[0] = t.touches[0], e[1] = t.changedTouches[0]) : t.touches.length === 0 && (e[0] = t.changedTouches[0], e[1] = t.changedTouches[1]) : (e[0] = t.touches[0], e[1] = t.touches[1]), e;
      }
      function xn(t) {
        for (var e = { pageX: 0, pageY: 0, clientX: 0, clientY: 0, screenX: 0, screenY: 0 }, n = 0; n < t.length; n++) {
          var i = t[n];
          for (var s in e) e[s] += i[s];
        }
        for (var c in e) e[c] /= t.length;
        return e;
      }
      function Pt(t) {
        if (!t.length) return null;
        var e = It(t), n = Math.min(e[0].pageX, e[1].pageX), i = Math.min(e[0].pageY, e[1].pageY), s = Math.max(e[0].pageX, e[1].pageX), c = Math.max(e[0].pageY, e[1].pageY);
        return { x: n, y: i, left: n, top: i, right: s, bottom: c, width: s - n, height: c - i };
      }
      function Ct(t, e) {
        var n = e + "X", i = e + "Y", s = It(t), c = s[0][n] - s[1][n], l = s[0][i] - s[1][i];
        return qe(c, l);
      }
      function Rt(t, e) {
        var n = e + "X", i = e + "Y", s = It(t), c = s[1][n] - s[0][n], l = s[1][i] - s[0][i];
        return 180 * Math.atan2(l, c) / Math.PI;
      }
      function En(t) {
        return v.string(t.pointerType) ? t.pointerType : v.number(t.pointerType) ? [void 0, void 0, "touch", "pen", "mouse"][t.pointerType] : /touch/.test(t.type || "") || t instanceof ee.Touch ? "touch" : "mouse";
      }
      function kn(t) {
        var e = v.func(t.composedPath) ? t.composedPath() : t.path;
        return [le(e ? e[0] : t.target), le(t.currentTarget)];
      }
      var ut = function() {
        function t(e) {
          y(this, t), this.immediatePropagationStopped = !1, this.propagationStopped = !1, this._interaction = e;
        }
        return P(t, [{ key: "preventDefault", value: function() {
        } }, { key: "stopPropagation", value: function() {
          this.propagationStopped = !0;
        } }, { key: "stopImmediatePropagation", value: function() {
          this.immediatePropagationStopped = this.propagationStopped = !0;
        } }]), t;
      }();
      Object.defineProperty(ut.prototype, "interaction", { get: function() {
        return this._interaction._proxy;
      }, set: function() {
      } });
      var An = function(t, e) {
        for (var n = 0; n < e.length; n++) {
          var i = e[n];
          t.push(i);
        }
        return t;
      }, Tn = function(t) {
        return An([], t);
      }, Ke = function(t, e) {
        for (var n = 0; n < t.length; n++) if (e(t[n], n, t)) return n;
        return -1;
      }, Ze = function(t, e) {
        return t[Ke(t, e)];
      }, Ye = function(t) {
        q(n, t);
        var e = ne(n);
        function n(i, s, c) {
          var l;
          y(this, n), (l = e.call(this, s._interaction)).dropzone = void 0, l.dragEvent = void 0, l.relatedTarget = void 0, l.draggable = void 0, l.propagationStopped = !1, l.immediatePropagationStopped = !1;
          var f = c === "dragleave" ? i.prev : i.cur, h = f.element, g = f.dropzone;
          return l.type = c, l.target = h, l.currentTarget = h, l.dropzone = g, l.dragEvent = s, l.relatedTarget = s.target, l.draggable = s.interactable, l.timeStamp = s.timeStamp, l;
        }
        return P(n, [{ key: "reject", value: function() {
          var i = this, s = this._interaction.dropState;
          if (this.type === "dropactivate" || this.dropzone && s.cur.dropzone === this.dropzone && s.cur.element === this.target) if (s.prev.dropzone = this.dropzone, s.prev.element = this.target, s.rejected = !0, s.events.enter = null, this.stopImmediatePropagation(), this.type === "dropactivate") {
            var c = s.activeDrops, l = Ke(c, function(h) {
              var g = h.dropzone, p = h.element;
              return g === i.dropzone && p === i.target;
            });
            s.activeDrops.splice(l, 1);
            var f = new n(s, this.dragEvent, "dropdeactivate");
            f.dropzone = this.dropzone, f.target = this.target, this.dropzone.fire(f);
          } else this.dropzone.fire(new n(s, this.dragEvent, "dragleave"));
        } }, { key: "preventDefault", value: function() {
        } }, { key: "stopPropagation", value: function() {
          this.propagationStopped = !0;
        } }, { key: "stopImmediatePropagation", value: function() {
          this.immediatePropagationStopped = this.propagationStopped = !0;
        } }]), n;
      }(ut);
      function Sn(t, e) {
        for (var n = 0, i = t.slice(); n < i.length; n++) {
          var s = i[n], c = s.dropzone, l = s.element;
          e.dropzone = c, e.target = l, c.fire(e), e.propagationStopped = e.immediatePropagationStopped = !1;
        }
      }
      function Dt(t, e) {
        for (var n = function(c, l) {
          for (var f = [], h = 0, g = c.interactables.list; h < g.length; h++) {
            var p = g[h];
            if (p.options.drop.enabled) {
              var m = p.options.drop.accept;
              if (!(v.element(m) && m !== l || v.string(m) && !D(l, m) || v.func(m) && !m({ dropzone: p, draggableElement: l }))) for (var b = 0, A = p.getAllElements(); b < A.length; b++) {
                var E = A[b];
                E !== l && f.push({ dropzone: p, element: E, rect: p.getRect(E) });
              }
            }
          }
          return f;
        }(t, e), i = 0; i < n.length; i++) {
          var s = n[i];
          s.rect = s.dropzone.getRect(s.element);
        }
        return n;
      }
      function On(t, e, n) {
        for (var i = t.dropState, s = t.interactable, c = t.element, l = [], f = 0, h = i.activeDrops; f < h.length; f++) {
          var g = h[f], p = g.dropzone, m = g.element, b = g.rect, A = p.dropCheck(e, n, s, c, m, b);
          l.push(A ? m : null);
        }
        var E = function(O) {
          for (var R, C, B, V = [], W = 0; W < O.length; W++) {
            var z = O[W], U = O[R];
            if (z && W !== R) if (U) {
              var he = Q(z), $ = Q(U);
              if (he !== z.ownerDocument) if ($ !== z.ownerDocument) if (he !== $) {
                V = V.length ? V : te(U);
                var me = void 0;
                if (U instanceof ee.HTMLElement && z instanceof ee.SVGElement && !(z instanceof ee.SVGSVGElement)) {
                  if (z === $) continue;
                  me = z.ownerSVGElement;
                } else me = z;
                for (var we = te(me, U.ownerDocument), Pe = 0; we[Pe] && we[Pe] === V[Pe]; ) Pe++;
                var yt = [we[Pe - 1], we[Pe], V[Pe]];
                if (yt[0]) for (var et = yt[0].lastChild; et; ) {
                  if (et === yt[1]) {
                    R = W, V = we;
                    break;
                  }
                  if (et === yt[2]) break;
                  et = et.previousSibling;
                }
              } else B = U, (parseInt(S(C = z).getComputedStyle(C).zIndex, 10) || 0) >= (parseInt(S(B).getComputedStyle(B).zIndex, 10) || 0) && (R = W);
              else R = W;
            } else R = W;
          }
          return R;
        }(l);
        return i.activeDrops[E] || null;
      }
      function Bt(t, e, n) {
        var i = t.dropState, s = { enter: null, leave: null, activate: null, deactivate: null, move: null, drop: null };
        return n.type === "dragstart" && (s.activate = new Ye(i, n, "dropactivate"), s.activate.target = null, s.activate.dropzone = null), n.type === "dragend" && (s.deactivate = new Ye(i, n, "dropdeactivate"), s.deactivate.target = null, s.deactivate.dropzone = null), i.rejected || (i.cur.element !== i.prev.element && (i.prev.dropzone && (s.leave = new Ye(i, n, "dragleave"), n.dragLeave = s.leave.target = i.prev.element, n.prevDropzone = s.leave.dropzone = i.prev.dropzone), i.cur.dropzone && (s.enter = new Ye(i, n, "dragenter"), n.dragEnter = i.cur.element, n.dropzone = i.cur.dropzone)), n.type === "dragend" && i.cur.dropzone && (s.drop = new Ye(i, n, "drop"), n.dropzone = i.cur.dropzone, n.relatedTarget = i.cur.element), n.type === "dragmove" && i.cur.dropzone && (s.move = new Ye(i, n, "dropmove"), n.dropzone = i.cur.dropzone)), s;
      }
      function Lt(t, e) {
        var n = t.dropState, i = n.activeDrops, s = n.cur, c = n.prev;
        e.leave && c.dropzone.fire(e.leave), e.enter && s.dropzone.fire(e.enter), e.move && s.dropzone.fire(e.move), e.drop && s.dropzone.fire(e.drop), e.deactivate && Sn(i, e.deactivate), n.prev.dropzone = s.dropzone, n.prev.element = s.element;
      }
      function Mn(t, e) {
        var n = t.interaction, i = t.iEvent, s = t.event;
        if (i.type === "dragmove" || i.type === "dragend") {
          var c = n.dropState;
          e.dynamicDrop && (c.activeDrops = Dt(e, n.element));
          var l = i, f = On(n, l, s);
          c.rejected = c.rejected && !!f && f.dropzone === c.cur.dropzone && f.element === c.cur.element, c.cur.dropzone = f && f.dropzone, c.cur.element = f && f.element, c.events = Bt(n, 0, l);
        }
      }
      var In = { id: "actions/drop", install: function(t) {
        var e = t.actions, n = t.interactStatic, i = t.Interactable, s = t.defaults;
        t.usePlugin(ae), i.prototype.dropzone = function(c) {
          return function(l, f) {
            if (v.object(f)) {
              if (l.options.drop.enabled = f.enabled !== !1, f.listeners) {
                var h = _e(f.listeners), g = Object.keys(h).reduce(function(m, b) {
                  return m[/^(enter|leave)/.test(b) ? "drag".concat(b) : /^(activate|deactivate|move)/.test(b) ? "drop".concat(b) : b] = h[b], m;
                }, {}), p = l.options.drop.listeners;
                p && l.off(p), l.on(g), l.options.drop.listeners = g;
              }
              return v.func(f.ondrop) && l.on("drop", f.ondrop), v.func(f.ondropactivate) && l.on("dropactivate", f.ondropactivate), v.func(f.ondropdeactivate) && l.on("dropdeactivate", f.ondropdeactivate), v.func(f.ondragenter) && l.on("dragenter", f.ondragenter), v.func(f.ondragleave) && l.on("dragleave", f.ondragleave), v.func(f.ondropmove) && l.on("dropmove", f.ondropmove), /^(pointer|center)$/.test(f.overlap) ? l.options.drop.overlap = f.overlap : v.number(f.overlap) && (l.options.drop.overlap = Math.max(Math.min(1, f.overlap), 0)), "accept" in f && (l.options.drop.accept = f.accept), "checker" in f && (l.options.drop.checker = f.checker), l;
            }
            return v.bool(f) ? (l.options.drop.enabled = f, l) : l.options.drop;
          }(this, c);
        }, i.prototype.dropCheck = function(c, l, f, h, g, p) {
          return function(m, b, A, E, O, R, C) {
            var B = !1;
            if (!(C = C || m.getRect(R))) return !!m.options.drop.checker && m.options.drop.checker(b, A, B, m, R, E, O);
            var V = m.options.drop.overlap;
            if (V === "pointer") {
              var W = Ue(E, O, "drag"), z = wn(b);
              z.x += W.x, z.y += W.y;
              var U = z.x > C.left && z.x < C.right, he = z.y > C.top && z.y < C.bottom;
              B = U && he;
            }
            var $ = E.getRect(O);
            if ($ && V === "center") {
              var me = $.left + $.width / 2, we = $.top + $.height / 2;
              B = me >= C.left && me <= C.right && we >= C.top && we <= C.bottom;
            }
            return $ && v.number(V) && (B = Math.max(0, Math.min(C.right, $.right) - Math.max(C.left, $.left)) * Math.max(0, Math.min(C.bottom, $.bottom) - Math.max(C.top, $.top)) / ($.width * $.height) >= V), m.options.drop.checker && (B = m.options.drop.checker(b, A, B, m, R, E, O)), B;
          }(this, c, l, f, h, g, p);
        }, n.dynamicDrop = function(c) {
          return v.bool(c) ? (t.dynamicDrop = c, n) : t.dynamicDrop;
        }, L(e.phaselessTypes, { dragenter: !0, dragleave: !0, dropactivate: !0, dropdeactivate: !0, dropmove: !0, drop: !0 }), e.methodDict.drop = "dropzone", t.dynamicDrop = !1, s.actions.drop = In.defaults;
      }, listeners: { "interactions:before-action-start": function(t) {
        var e = t.interaction;
        e.prepared.name === "drag" && (e.dropState = { cur: { dropzone: null, element: null }, prev: { dropzone: null, element: null }, rejected: null, events: null, activeDrops: [] });
      }, "interactions:after-action-start": function(t, e) {
        var n = t.interaction, i = (t.event, t.iEvent);
        if (n.prepared.name === "drag") {
          var s = n.dropState;
          s.activeDrops = [], s.events = {}, s.activeDrops = Dt(e, n.element), s.events = Bt(n, 0, i), s.events.activate && (Sn(s.activeDrops, s.events.activate), e.fire("actions/drop:start", { interaction: n, dragEvent: i }));
        }
      }, "interactions:action-move": Mn, "interactions:after-action-move": function(t, e) {
        var n = t.interaction, i = t.iEvent;
        if (n.prepared.name === "drag") {
          var s = n.dropState;
          Lt(n, s.events), e.fire("actions/drop:move", { interaction: n, dragEvent: i }), s.events = {};
        }
      }, "interactions:action-end": function(t, e) {
        if (t.interaction.prepared.name === "drag") {
          var n = t.interaction, i = t.iEvent;
          Mn(t, e), Lt(n, n.dropState.events), e.fire("actions/drop:end", { interaction: n, dragEvent: i });
        }
      }, "interactions:stop": function(t) {
        var e = t.interaction;
        if (e.prepared.name === "drag") {
          var n = e.dropState;
          n && (n.activeDrops = null, n.events = null, n.cur.dropzone = null, n.cur.element = null, n.prev.dropzone = null, n.prev.element = null, n.rejected = !1);
        }
      } }, getActiveDrops: Dt, getDrop: On, getDropEvents: Bt, fireDropEvents: Lt, filterEventType: function(t) {
        return t.search("drag") === 0 || t.search("drop") === 0;
      }, defaults: { enabled: !1, accept: null, overlap: "pointer" } }, Lr = In;
      function _t(t) {
        var e = t.interaction, n = t.iEvent, i = t.phase;
        if (e.prepared.name === "gesture") {
          var s = e.pointers.map(function(g) {
            return g.pointer;
          }), c = i === "start", l = i === "end", f = e.interactable.options.deltaSource;
          if (n.touches = [s[0], s[1]], c) n.distance = Ct(s, f), n.box = Pt(s), n.scale = 1, n.ds = 0, n.angle = Rt(s, f), n.da = 0, e.gesture.startDistance = n.distance, e.gesture.startAngle = n.angle;
          else if (l || e.pointers.length < 2) {
            var h = e.prevEvent;
            n.distance = h.distance, n.box = h.box, n.scale = h.scale, n.ds = 0, n.angle = h.angle, n.da = 0;
          } else n.distance = Ct(s, f), n.box = Pt(s), n.scale = n.distance / e.gesture.startDistance, n.angle = Rt(s, f), n.ds = n.scale - e.gesture.scale, n.da = n.angle - e.gesture.angle;
          e.gesture.distance = n.distance, e.gesture.angle = n.angle, v.number(n.scale) && n.scale !== 1 / 0 && !isNaN(n.scale) && (e.gesture.scale = n.scale);
        }
      }
      var Ft = { id: "actions/gesture", before: ["actions/drag", "actions/resize"], install: function(t) {
        var e = t.actions, n = t.Interactable, i = t.defaults;
        n.prototype.gesturable = function(s) {
          return v.object(s) ? (this.options.gesture.enabled = s.enabled !== !1, this.setPerAction("gesture", s), this.setOnEvents("gesture", s), this) : v.bool(s) ? (this.options.gesture.enabled = s, this) : this.options.gesture;
        }, e.map.gesture = Ft, e.methodDict.gesture = "gesturable", i.actions.gesture = Ft.defaults;
      }, listeners: { "interactions:action-start": _t, "interactions:action-move": _t, "interactions:action-end": _t, "interactions:new": function(t) {
        t.interaction.gesture = { angle: 0, distance: 0, scale: 1, startAngle: 0, startDistance: 0 };
      }, "auto-start:check": function(t) {
        if (!(t.interaction.pointers.length < 2)) {
          var e = t.interactable.options.gesture;
          if (e && e.enabled) return t.action = { name: "gesture" }, !1;
        }
      } }, defaults: {}, getCursor: function() {
        return "";
      }, filterEventType: function(t) {
        return t.search("gesture") === 0;
      } }, _r = Ft;
      function Fr(t, e, n, i, s, c, l) {
        if (!e) return !1;
        if (e === !0) {
          var f = v.number(c.width) ? c.width : c.right - c.left, h = v.number(c.height) ? c.height : c.bottom - c.top;
          if (l = Math.min(l, Math.abs((t === "left" || t === "right" ? f : h) / 2)), f < 0 && (t === "left" ? t = "right" : t === "right" && (t = "left")), h < 0 && (t === "top" ? t = "bottom" : t === "bottom" && (t = "top")), t === "left") {
            var g = f >= 0 ? c.left : c.right;
            return n.x < g + l;
          }
          if (t === "top") {
            var p = h >= 0 ? c.top : c.bottom;
            return n.y < p + l;
          }
          if (t === "right") return n.x > (f >= 0 ? c.right : c.left) - l;
          if (t === "bottom") return n.y > (h >= 0 ? c.bottom : c.top) - l;
        }
        return !!v.element(i) && (v.element(e) ? e === i : ce(i, e, s));
      }
      function Pn(t) {
        var e = t.iEvent, n = t.interaction;
        if (n.prepared.name === "resize" && n.resizeAxes) {
          var i = e;
          n.interactable.options.resize.square ? (n.resizeAxes === "y" ? i.delta.x = i.delta.y : i.delta.y = i.delta.x, i.axes = "xy") : (i.axes = n.resizeAxes, n.resizeAxes === "x" ? i.delta.y = 0 : n.resizeAxes === "y" && (i.delta.x = 0));
        }
      }
      var Me, Fe, Ie = { id: "actions/resize", before: ["actions/drag"], install: function(t) {
        var e = t.actions, n = t.browser, i = t.Interactable, s = t.defaults;
        Ie.cursors = function(c) {
          return c.isIe9 ? { x: "e-resize", y: "s-resize", xy: "se-resize", top: "n-resize", left: "w-resize", bottom: "s-resize", right: "e-resize", topleft: "se-resize", bottomright: "se-resize", topright: "ne-resize", bottomleft: "ne-resize" } : { x: "ew-resize", y: "ns-resize", xy: "nwse-resize", top: "ns-resize", left: "ew-resize", bottom: "ns-resize", right: "ew-resize", topleft: "nwse-resize", bottomright: "nwse-resize", topright: "nesw-resize", bottomleft: "nesw-resize" };
        }(n), Ie.defaultMargin = n.supportsTouch || n.supportsPointerEvent ? 20 : 10, i.prototype.resizable = function(c) {
          return function(l, f, h) {
            return v.object(f) ? (l.options.resize.enabled = f.enabled !== !1, l.setPerAction("resize", f), l.setOnEvents("resize", f), v.string(f.axis) && /^x$|^y$|^xy$/.test(f.axis) ? l.options.resize.axis = f.axis : f.axis === null && (l.options.resize.axis = h.defaults.actions.resize.axis), v.bool(f.preserveAspectRatio) ? l.options.resize.preserveAspectRatio = f.preserveAspectRatio : v.bool(f.square) && (l.options.resize.square = f.square), l) : v.bool(f) ? (l.options.resize.enabled = f, l) : l.options.resize;
          }(this, c, t);
        }, e.map.resize = Ie, e.methodDict.resize = "resizable", s.actions.resize = Ie.defaults;
      }, listeners: { "interactions:new": function(t) {
        t.interaction.resizeAxes = "xy";
      }, "interactions:action-start": function(t) {
        (function(e) {
          var n = e.iEvent, i = e.interaction;
          if (i.prepared.name === "resize" && i.prepared.edges) {
            var s = n, c = i.rect;
            i._rects = { start: L({}, c), corrected: L({}, c), previous: L({}, c), delta: { left: 0, right: 0, width: 0, top: 0, bottom: 0, height: 0 } }, s.edges = i.prepared.edges, s.rect = i._rects.corrected, s.deltaRect = i._rects.delta;
          }
        })(t), Pn(t);
      }, "interactions:action-move": function(t) {
        (function(e) {
          var n = e.iEvent, i = e.interaction;
          if (i.prepared.name === "resize" && i.prepared.edges) {
            var s = n, c = i.interactable.options.resize.invert, l = c === "reposition" || c === "negate", f = i.rect, h = i._rects, g = h.start, p = h.corrected, m = h.delta, b = h.previous;
            if (L(b, p), l) {
              if (L(p, f), c === "reposition") {
                if (p.top > p.bottom) {
                  var A = p.top;
                  p.top = p.bottom, p.bottom = A;
                }
                if (p.left > p.right) {
                  var E = p.left;
                  p.left = p.right, p.right = E;
                }
              }
            } else p.top = Math.min(f.top, g.bottom), p.bottom = Math.max(f.bottom, g.top), p.left = Math.min(f.left, g.right), p.right = Math.max(f.right, g.left);
            for (var O in p.width = p.right - p.left, p.height = p.bottom - p.top, p) m[O] = p[O] - b[O];
            s.edges = i.prepared.edges, s.rect = p, s.deltaRect = m;
          }
        })(t), Pn(t);
      }, "interactions:action-end": function(t) {
        var e = t.iEvent, n = t.interaction;
        if (n.prepared.name === "resize" && n.prepared.edges) {
          var i = e;
          i.edges = n.prepared.edges, i.rect = n._rects.corrected, i.deltaRect = n._rects.delta;
        }
      }, "auto-start:check": function(t) {
        var e = t.interaction, n = t.interactable, i = t.element, s = t.rect, c = t.buttons;
        if (s) {
          var l = L({}, e.coords.cur.page), f = n.options.resize;
          if (f && f.enabled && (!e.pointerIsDown || !/mouse|pointer/.test(e.pointerType) || (c & f.mouseButtons) != 0)) {
            if (v.object(f.edges)) {
              var h = { left: !1, right: !1, top: !1, bottom: !1 };
              for (var g in h) h[g] = Fr(g, f.edges[g], l, e._latestPointer.eventTarget, i, s, f.margin || Ie.defaultMargin);
              h.left = h.left && !h.right, h.top = h.top && !h.bottom, (h.left || h.right || h.top || h.bottom) && (t.action = { name: "resize", edges: h });
            } else {
              var p = f.axis !== "y" && l.x > s.right - Ie.defaultMargin, m = f.axis !== "x" && l.y > s.bottom - Ie.defaultMargin;
              (p || m) && (t.action = { name: "resize", axes: (p ? "x" : "") + (m ? "y" : "") });
            }
            return !t.action && void 0;
          }
        }
      } }, defaults: { square: !1, preserveAspectRatio: !1, axis: "xy", margin: NaN, edges: null, invert: "none" }, cursors: null, getCursor: function(t) {
        var e = t.edges, n = t.axis, i = t.name, s = Ie.cursors, c = null;
        if (n) c = s[i + n];
        else if (e) {
          for (var l = "", f = 0, h = ["top", "bottom", "left", "right"]; f < h.length; f++) {
            var g = h[f];
            e[g] && (l += g);
          }
          c = s[l];
        }
        return c;
      }, filterEventType: function(t) {
        return t.search("resize") === 0;
      }, defaultMargin: null }, Nr = Ie, Yr = { id: "actions", install: function(t) {
        t.usePlugin(_r), t.usePlugin(Nr), t.usePlugin(ae), t.usePlugin(Lr);
      } }, Cn = 0, Ce = { request: function(t) {
        return Me(t);
      }, cancel: function(t) {
        return Fe(t);
      }, init: function(t) {
        if (Me = t.requestAnimationFrame, Fe = t.cancelAnimationFrame, !Me) for (var e = ["ms", "moz", "webkit", "o"], n = 0; n < e.length; n++) {
          var i = e[n];
          Me = t["".concat(i, "RequestAnimationFrame")], Fe = t["".concat(i, "CancelAnimationFrame")] || t["".concat(i, "CancelRequestAnimationFrame")];
        }
        Me = Me && Me.bind(t), Fe = Fe && Fe.bind(t), Me || (Me = function(s) {
          var c = Date.now(), l = Math.max(0, 16 - (c - Cn)), f = t.setTimeout(function() {
            s(c + l);
          }, l);
          return Cn = c + l, f;
        }, Fe = function(s) {
          return clearTimeout(s);
        });
      } }, j = { defaults: { enabled: !1, margin: 60, container: null, speed: 300 }, now: Date.now, interaction: null, i: 0, x: 0, y: 0, isScrolling: !1, prevTime: 0, margin: 0, speed: 0, start: function(t) {
        j.isScrolling = !0, Ce.cancel(j.i), t.autoScroll = j, j.interaction = t, j.prevTime = j.now(), j.i = Ce.request(j.scroll);
      }, stop: function() {
        j.isScrolling = !1, j.interaction && (j.interaction.autoScroll = null), Ce.cancel(j.i);
      }, scroll: function() {
        var t = j.interaction, e = t.interactable, n = t.element, i = t.prepared.name, s = e.options[i].autoScroll, c = Rn(s.container, e, n), l = j.now(), f = (l - j.prevTime) / 1e3, h = s.speed * f;
        if (h >= 1) {
          var g = { x: j.x * h, y: j.y * h };
          if (g.x || g.y) {
            var p = Dn(c);
            v.window(c) ? c.scrollBy(g.x, g.y) : c && (c.scrollLeft += g.x, c.scrollTop += g.y);
            var m = Dn(c), b = { x: m.x - p.x, y: m.y - p.y };
            (b.x || b.y) && e.fire({ type: "autoscroll", target: n, interactable: e, delta: b, interaction: t, container: c });
          }
          j.prevTime = l;
        }
        j.isScrolling && (Ce.cancel(j.i), j.i = Ce.request(j.scroll));
      }, check: function(t, e) {
        var n;
        return (n = t.options[e].autoScroll) == null ? void 0 : n.enabled;
      }, onInteractionMove: function(t) {
        var e = t.interaction, n = t.pointer;
        if (e.interacting() && j.check(e.interactable, e.prepared.name)) if (e.simulation) j.x = j.y = 0;
        else {
          var i, s, c, l, f = e.interactable, h = e.element, g = e.prepared.name, p = f.options[g].autoScroll, m = Rn(p.container, f, h);
          if (v.window(m)) l = n.clientX < j.margin, i = n.clientY < j.margin, s = n.clientX > m.innerWidth - j.margin, c = n.clientY > m.innerHeight - j.margin;
          else {
            var b = Ee(m);
            l = n.clientX < b.left + j.margin, i = n.clientY < b.top + j.margin, s = n.clientX > b.right - j.margin, c = n.clientY > b.bottom - j.margin;
          }
          j.x = s ? 1 : l ? -1 : 0, j.y = c ? 1 : i ? -1 : 0, j.isScrolling || (j.margin = p.margin, j.speed = p.speed, j.start(e));
        }
      } };
      function Rn(t, e, n) {
        return (v.string(t) ? vn(t, e, n) : t) || S(n);
      }
      function Dn(t) {
        return v.window(t) && (t = window.document.body), { x: t.scrollLeft, y: t.scrollTop };
      }
      var zr = { id: "auto-scroll", install: function(t) {
        var e = t.defaults, n = t.actions;
        t.autoScroll = j, j.now = function() {
          return t.now();
        }, n.phaselessTypes.autoscroll = !0, e.perAction.autoScroll = j.defaults;
      }, listeners: { "interactions:new": function(t) {
        t.interaction.autoScroll = null;
      }, "interactions:destroy": function(t) {
        t.interaction.autoScroll = null, j.stop(), j.interaction && (j.interaction = null);
      }, "interactions:stop": j.stop, "interactions:action-move": function(t) {
        return j.onInteractionMove(t);
      } } }, jr = zr;
      function He(t, e) {
        var n = !1;
        return function() {
          return n || (pe.console.warn(e), n = !0), t.apply(this, arguments);
        };
      }
      function Nt(t, e) {
        return t.name = e.name, t.axis = e.axis, t.edges = e.edges, t;
      }
      function Gr(t) {
        return v.bool(t) ? (this.options.styleCursor = t, this) : t === null ? (delete this.options.styleCursor, this) : this.options.styleCursor;
      }
      function Vr(t) {
        return v.func(t) ? (this.options.actionChecker = t, this) : t === null ? (delete this.options.actionChecker, this) : this.options.actionChecker;
      }
      var Ur = { id: "auto-start/interactableMethods", install: function(t) {
        var e = t.Interactable;
        e.prototype.getAction = function(n, i, s, c) {
          var l = function(f, h, g, p, m) {
            var b = f.getRect(p), A = h.buttons || { 0: 1, 1: 4, 3: 8, 4: 16 }[h.button], E = { action: null, interactable: f, interaction: g, element: p, rect: b, buttons: A };
            return m.fire("auto-start:check", E), E.action;
          }(this, i, s, c, t);
          return this.options.actionChecker ? this.options.actionChecker(n, i, l, this, c, s) : l;
        }, e.prototype.ignoreFrom = He(function(n) {
          return this._backCompatOption("ignoreFrom", n);
        }, "Interactable.ignoreFrom() has been deprecated. Use Interactble.draggable({ignoreFrom: newValue})."), e.prototype.allowFrom = He(function(n) {
          return this._backCompatOption("allowFrom", n);
        }, "Interactable.allowFrom() has been deprecated. Use Interactble.draggable({allowFrom: newValue})."), e.prototype.actionChecker = Vr, e.prototype.styleCursor = Gr;
      } };
      function Bn(t, e, n, i, s) {
        return e.testIgnoreAllow(e.options[t.name], n, i) && e.options[t.name].enabled && lt(e, n, t, s) ? t : null;
      }
      function qr(t, e, n, i, s, c, l) {
        for (var f = 0, h = i.length; f < h; f++) {
          var g = i[f], p = s[f], m = g.getAction(e, n, t, p);
          if (m) {
            var b = Bn(m, g, p, c, l);
            if (b) return { action: b, interactable: g, element: p };
          }
        }
        return { action: null, interactable: null, element: null };
      }
      function Ln(t, e, n, i, s) {
        var c = [], l = [], f = i;
        function h(p) {
          c.push(p), l.push(f);
        }
        for (; v.element(f); ) {
          c = [], l = [], s.interactables.forEachMatch(f, h);
          var g = qr(t, e, n, c, l, i, s);
          if (g.action && !g.interactable.options[g.action.name].manualStart) return g;
          f = Y(f);
        }
        return { action: null, interactable: null, element: null };
      }
      function _n(t, e, n) {
        var i = e.action, s = e.interactable, c = e.element;
        i = i || { name: null }, t.interactable = s, t.element = c, Nt(t.prepared, i), t.rect = s && i.name ? s.getRect(c) : null, Nn(t, n), n.fire("autoStart:prepared", { interaction: t });
      }
      function lt(t, e, n, i) {
        var s = t.options, c = s[n.name].max, l = s[n.name].maxPerElement, f = i.autoStart.maxInteractions, h = 0, g = 0, p = 0;
        if (!(c && l && f)) return !1;
        for (var m = 0, b = i.interactions.list; m < b.length; m++) {
          var A = b[m], E = A.prepared.name;
          if (A.interacting() && (++h >= f || A.interactable === t && ((g += E === n.name ? 1 : 0) >= c || A.element === e && (p++, E === n.name && p >= l))))
            return !1;
        }
        return f > 0;
      }
      function Fn(t, e) {
        return v.number(t) ? (e.autoStart.maxInteractions = t, this) : e.autoStart.maxInteractions;
      }
      function Yt(t, e, n) {
        var i = n.autoStart.cursorElement;
        i && i !== t && (i.style.cursor = ""), t.ownerDocument.documentElement.style.cursor = e, t.style.cursor = e, n.autoStart.cursorElement = e ? t : null;
      }
      function Nn(t, e) {
        var n = t.interactable, i = t.element, s = t.prepared;
        if (t.pointerType === "mouse" && n && n.options.styleCursor) {
          var c = "";
          if (s.name) {
            var l = n.options[s.name].cursorChecker;
            c = v.func(l) ? l(s, n, i, t._interacting) : e.actions.map[s.name].getCursor(s);
          }
          Yt(t.element, c || "", e);
        } else e.autoStart.cursorElement && Yt(e.autoStart.cursorElement, "", e);
      }
      var Wr = { id: "auto-start/base", before: ["actions"], install: function(t) {
        var e = t.interactStatic, n = t.defaults;
        t.usePlugin(Ur), n.base.actionChecker = null, n.base.styleCursor = !0, L(n.perAction, { manualStart: !1, max: 1 / 0, maxPerElement: 1, allowFrom: null, ignoreFrom: null, mouseButtons: 1 }), e.maxInteractions = function(i) {
          return Fn(i, t);
        }, t.autoStart = { maxInteractions: 1 / 0, withinInteractionLimit: lt, cursorElement: null };
      }, listeners: { "interactions:down": function(t, e) {
        var n = t.interaction, i = t.pointer, s = t.event, c = t.eventTarget;
        n.interacting() || _n(n, Ln(n, i, s, c, e), e);
      }, "interactions:move": function(t, e) {
        (function(n, i) {
          var s = n.interaction, c = n.pointer, l = n.event, f = n.eventTarget;
          s.pointerType !== "mouse" || s.pointerIsDown || s.interacting() || _n(s, Ln(s, c, l, f, i), i);
        })(t, e), function(n, i) {
          var s = n.interaction;
          if (s.pointerIsDown && !s.interacting() && s.pointerWasMoved && s.prepared.name) {
            i.fire("autoStart:before-start", n);
            var c = s.interactable, l = s.prepared.name;
            l && c && (c.options[l].manualStart || !lt(c, s.element, s.prepared, i) ? s.stop() : (s.start(s.prepared, c, s.element), Nn(s, i)));
          }
        }(t, e);
      }, "interactions:stop": function(t, e) {
        var n = t.interaction, i = n.interactable;
        i && i.options.styleCursor && Yt(n.element, "", e);
      } }, maxInteractions: Fn, withinInteractionLimit: lt, validateAction: Bn }, zt = Wr, Kr = { id: "auto-start/dragAxis", listeners: { "autoStart:before-start": function(t, e) {
        var n = t.interaction, i = t.eventTarget, s = t.dx, c = t.dy;
        if (n.prepared.name === "drag") {
          var l = Math.abs(s), f = Math.abs(c), h = n.interactable.options.drag, g = h.startAxis, p = l > f ? "x" : l < f ? "y" : "xy";
          if (n.prepared.axis = h.lockAxis === "start" ? p[0] : h.lockAxis, p !== "xy" && g !== "xy" && g !== p) {
            n.prepared.name = null;
            for (var m = i, b = function(E) {
              if (E !== n.interactable) {
                var O = n.interactable.options.drag;
                if (!O.manualStart && E.testIgnoreAllow(O, m, i)) {
                  var R = E.getAction(n.downPointer, n.downEvent, n, m);
                  if (R && R.name === "drag" && function(C, B) {
                    if (!B) return !1;
                    var V = B.options.drag.startAxis;
                    return C === "xy" || V === "xy" || V === C;
                  }(p, E) && zt.validateAction(R, E, m, i, e)) return E;
                }
              }
            }; v.element(m); ) {
              var A = e.interactables.forEachMatch(m, b);
              if (A) {
                n.prepared.name = "drag", n.interactable = A, n.element = m;
                break;
              }
              m = Y(m);
            }
          }
        }
      } } };
      function jt(t) {
        var e = t.prepared && t.prepared.name;
        if (!e) return null;
        var n = t.interactable.options;
        return n[e].hold || n[e].delay;
      }
      var Zr = { id: "auto-start/hold", install: function(t) {
        var e = t.defaults;
        t.usePlugin(zt), e.perAction.hold = 0, e.perAction.delay = 0;
      }, listeners: { "interactions:new": function(t) {
        t.interaction.autoStartHoldTimer = null;
      }, "autoStart:prepared": function(t) {
        var e = t.interaction, n = jt(e);
        n > 0 && (e.autoStartHoldTimer = setTimeout(function() {
          e.start(e.prepared, e.interactable, e.element);
        }, n));
      }, "interactions:move": function(t) {
        var e = t.interaction, n = t.duplicate;
        e.autoStartHoldTimer && e.pointerWasMoved && !n && (clearTimeout(e.autoStartHoldTimer), e.autoStartHoldTimer = null);
      }, "autoStart:before-start": function(t) {
        var e = t.interaction;
        jt(e) > 0 && (e.prepared.name = null);
      } }, getHoldDuration: jt }, Hr = Zr, Jr = { id: "auto-start", install: function(t) {
        t.usePlugin(zt), t.usePlugin(Hr), t.usePlugin(Kr);
      } }, Qr = function(t) {
        return /^(always|never|auto)$/.test(t) ? (this.options.preventDefault = t, this) : v.bool(t) ? (this.options.preventDefault = t ? "always" : "never", this) : this.options.preventDefault;
      };
      function Xr(t) {
        var e = t.interaction, n = t.event;
        e.interactable && e.interactable.checkAndPreventDefault(n);
      }
      var Yn = { id: "core/interactablePreventDefault", install: function(t) {
        var e = t.Interactable;
        e.prototype.preventDefault = Qr, e.prototype.checkAndPreventDefault = function(n) {
          return function(i, s, c) {
            var l = i.options.preventDefault;
            if (l !== "never") if (l !== "always") {
              if (s.events.supportsPassive && /^touch(start|move)$/.test(c.type)) {
                var f = S(c.target).document, h = s.getDocOptions(f);
                if (!h || !h.events || h.events.passive !== !1) return;
              }
              /^(mouse|pointer|touch)*(down|start)/i.test(c.type) || v.element(c.target) && D(c.target, "input,select,textarea,[contenteditable=true],[contenteditable=true] *") || c.preventDefault();
            } else c.preventDefault();
          }(this, t, n);
        }, t.interactions.docEvents.push({ type: "dragstart", listener: function(n) {
          for (var i = 0, s = t.interactions.list; i < s.length; i++) {
            var c = s[i];
            if (c.element && (c.element === n.target || k(c.element, n.target))) return void c.interactable.checkAndPreventDefault(n);
          }
        } });
      }, listeners: ["down", "move", "up", "cancel"].reduce(function(t, e) {
        return t["interactions:".concat(e)] = Xr, t;
      }, {}) };
      function ft(t, e) {
        if (e.phaselessTypes[t]) return !0;
        for (var n in e.map) if (t.indexOf(n) === 0 && t.substr(n.length) in e.phases) return !0;
        return !1;
      }
      function ze(t) {
        var e = {};
        for (var n in t) {
          var i = t[n];
          v.plainObject(i) ? e[n] = ze(i) : v.array(i) ? e[n] = Tn(i) : e[n] = i;
        }
        return e;
      }
      var Gt = function() {
        function t(e) {
          y(this, t), this.states = [], this.startOffset = { left: 0, right: 0, top: 0, bottom: 0 }, this.startDelta = void 0, this.result = void 0, this.endResult = void 0, this.startEdges = void 0, this.edges = void 0, this.interaction = void 0, this.interaction = e, this.result = ht(), this.edges = { left: !1, right: !1, top: !1, bottom: !1 };
        }
        return P(t, [{ key: "start", value: function(e, n) {
          var i, s, c = e.phase, l = this.interaction, f = function(g) {
            var p = g.interactable.options[g.prepared.name], m = p.modifiers;
            return m && m.length ? m : ["snap", "snapSize", "snapEdges", "restrict", "restrictEdges", "restrictSize"].map(function(b) {
              var A = p[b];
              return A && A.enabled && { options: A, methods: A._methods };
            }).filter(function(b) {
              return !!b;
            });
          }(l);
          this.prepareStates(f), this.startEdges = L({}, l.edges), this.edges = L({}, this.startEdges), this.startOffset = (i = l.rect, s = n, i ? { left: s.x - i.left, top: s.y - i.top, right: i.right - s.x, bottom: i.bottom - s.y } : { left: 0, top: 0, right: 0, bottom: 0 }), this.startDelta = { x: 0, y: 0 };
          var h = this.fillArg({ phase: c, pageCoords: n, preEnd: !1 });
          return this.result = ht(), this.startAll(h), this.result = this.setAll(h);
        } }, { key: "fillArg", value: function(e) {
          var n = this.interaction;
          return e.interaction = n, e.interactable = n.interactable, e.element = n.element, e.rect || (e.rect = n.rect), e.edges || (e.edges = this.startEdges), e.startOffset = this.startOffset, e;
        } }, { key: "startAll", value: function(e) {
          for (var n = 0, i = this.states; n < i.length; n++) {
            var s = i[n];
            s.methods.start && (e.state = s, s.methods.start(e));
          }
        } }, { key: "setAll", value: function(e) {
          var n = e.phase, i = e.preEnd, s = e.skipModifiers, c = e.rect, l = e.edges;
          e.coords = L({}, e.pageCoords), e.rect = L({}, c), e.edges = L({}, l);
          for (var f = s ? this.states.slice(s) : this.states, h = ht(e.coords, e.rect), g = 0; g < f.length; g++) {
            var p, m = f[g], b = m.options, A = L({}, e.coords), E = null;
            (p = m.methods) != null && p.set && this.shouldDo(b, i, n) && (e.state = m, E = m.methods.set(e), ot(e.edges, e.rect, { x: e.coords.x - A.x, y: e.coords.y - A.y })), h.eventProps.push(E);
          }
          L(this.edges, e.edges), h.delta.x = e.coords.x - e.pageCoords.x, h.delta.y = e.coords.y - e.pageCoords.y, h.rectDelta.left = e.rect.left - c.left, h.rectDelta.right = e.rect.right - c.right, h.rectDelta.top = e.rect.top - c.top, h.rectDelta.bottom = e.rect.bottom - c.bottom;
          var O = this.result.coords, R = this.result.rect;
          if (O && R) {
            var C = h.rect.left !== R.left || h.rect.right !== R.right || h.rect.top !== R.top || h.rect.bottom !== R.bottom;
            h.changed = C || O.x !== h.coords.x || O.y !== h.coords.y;
          }
          return h;
        } }, { key: "applyToInteraction", value: function(e) {
          var n = this.interaction, i = e.phase, s = n.coords.cur, c = n.coords.start, l = this.result, f = this.startDelta, h = l.delta;
          i === "start" && L(this.startDelta, l.delta);
          for (var g = 0, p = [[c, f], [s, h]]; g < p.length; g++) {
            var m = p[g], b = m[0], A = m[1];
            b.page.x += A.x, b.page.y += A.y, b.client.x += A.x, b.client.y += A.y;
          }
          var E = this.result.rectDelta, O = e.rect || n.rect;
          O.left += E.left, O.right += E.right, O.top += E.top, O.bottom += E.bottom, O.width = O.right - O.left, O.height = O.bottom - O.top;
        } }, { key: "setAndApply", value: function(e) {
          var n = this.interaction, i = e.phase, s = e.preEnd, c = e.skipModifiers, l = this.setAll(this.fillArg({ preEnd: s, phase: i, pageCoords: e.modifiedCoords || n.coords.cur.page }));
          if (this.result = l, !l.changed && (!c || c < this.states.length) && n.interacting()) return !1;
          if (e.modifiedCoords) {
            var f = n.coords.cur.page, h = { x: e.modifiedCoords.x - f.x, y: e.modifiedCoords.y - f.y };
            l.coords.x += h.x, l.coords.y += h.y, l.delta.x += h.x, l.delta.y += h.y;
          }
          this.applyToInteraction(e);
        } }, { key: "beforeEnd", value: function(e) {
          var n = e.interaction, i = e.event, s = this.states;
          if (s && s.length) {
            for (var c = !1, l = 0; l < s.length; l++) {
              var f = s[l];
              e.state = f;
              var h = f.options, g = f.methods, p = g.beforeEnd && g.beforeEnd(e);
              if (p) return this.endResult = p, !1;
              c = c || !c && this.shouldDo(h, !0, e.phase, !0);
            }
            c && n.move({ event: i, preEnd: !0 });
          }
        } }, { key: "stop", value: function(e) {
          var n = e.interaction;
          if (this.states && this.states.length) {
            var i = L({ states: this.states, interactable: n.interactable, element: n.element, rect: null }, e);
            this.fillArg(i);
            for (var s = 0, c = this.states; s < c.length; s++) {
              var l = c[s];
              i.state = l, l.methods.stop && l.methods.stop(i);
            }
            this.states = null, this.endResult = null;
          }
        } }, { key: "prepareStates", value: function(e) {
          this.states = [];
          for (var n = 0; n < e.length; n++) {
            var i = e[n], s = i.options, c = i.methods, l = i.name;
            this.states.push({ options: s, methods: c, index: n, name: l });
          }
          return this.states;
        } }, { key: "restoreInteractionCoords", value: function(e) {
          var n = e.interaction, i = n.coords, s = n.rect, c = n.modification;
          if (c.result) {
            for (var l = c.startDelta, f = c.result, h = f.delta, g = f.rectDelta, p = 0, m = [[i.start, l], [i.cur, h]]; p < m.length; p++) {
              var b = m[p], A = b[0], E = b[1];
              A.page.x -= E.x, A.page.y -= E.y, A.client.x -= E.x, A.client.y -= E.y;
            }
            s.left -= g.left, s.right -= g.right, s.top -= g.top, s.bottom -= g.bottom;
          }
        } }, { key: "shouldDo", value: function(e, n, i, s) {
          return !(!e || e.enabled === !1 || s && !e.endOnly || e.endOnly && !n || i === "start" && !e.setStart);
        } }, { key: "copyFrom", value: function(e) {
          this.startOffset = e.startOffset, this.startDelta = e.startDelta, this.startEdges = e.startEdges, this.edges = e.edges, this.states = e.states.map(function(n) {
            return ze(n);
          }), this.result = ht(L({}, e.result.coords), L({}, e.result.rect));
        } }, { key: "destroy", value: function() {
          for (var e in this) this[e] = null;
        } }]), t;
      }();
      function ht(t, e) {
        return { rect: e, coords: t, delta: { x: 0, y: 0 }, rectDelta: { left: 0, right: 0, top: 0, bottom: 0 }, eventProps: [], changed: !0 };
      }
      function Re(t, e) {
        var n = t.defaults, i = { start: t.start, set: t.set, beforeEnd: t.beforeEnd, stop: t.stop }, s = function(c) {
          var l = c || {};
          for (var f in l.enabled = l.enabled !== !1, n) f in l || (l[f] = n[f]);
          var h = { options: l, methods: i, name: e, enable: function() {
            return l.enabled = !0, h;
          }, disable: function() {
            return l.enabled = !1, h;
          } };
          return h;
        };
        return e && typeof e == "string" && (s._defaults = n, s._methods = i), s;
      }
      function Je(t) {
        var e = t.iEvent, n = t.interaction.modification.result;
        n && (e.modifiers = n.eventProps);
      }
      var $r = { id: "modifiers/base", before: ["actions"], install: function(t) {
        t.defaults.perAction.modifiers = [];
      }, listeners: { "interactions:new": function(t) {
        var e = t.interaction;
        e.modification = new Gt(e);
      }, "interactions:before-action-start": function(t) {
        var e = t.interaction, n = t.interaction.modification;
        n.start(t, e.coords.start.page), e.edges = n.edges, n.applyToInteraction(t);
      }, "interactions:before-action-move": function(t) {
        var e = t.interaction, n = e.modification, i = n.setAndApply(t);
        return e.edges = n.edges, i;
      }, "interactions:before-action-end": function(t) {
        var e = t.interaction, n = e.modification, i = n.beforeEnd(t);
        return e.edges = n.startEdges, i;
      }, "interactions:action-start": Je, "interactions:action-move": Je, "interactions:action-end": Je, "interactions:after-action-start": function(t) {
        return t.interaction.modification.restoreInteractionCoords(t);
      }, "interactions:after-action-move": function(t) {
        return t.interaction.modification.restoreInteractionCoords(t);
      }, "interactions:stop": function(t) {
        return t.interaction.modification.stop(t);
      } } }, zn = $r, jn = { base: { preventDefault: "auto", deltaSource: "page" }, perAction: { enabled: !1, origin: { x: 0, y: 0 } }, actions: {} }, Vt = function(t) {
        q(n, t);
        var e = ne(n);
        function n(i, s, c, l, f, h, g) {
          var p;
          y(this, n), (p = e.call(this, i)).relatedTarget = null, p.screenX = void 0, p.screenY = void 0, p.button = void 0, p.buttons = void 0, p.ctrlKey = void 0, p.shiftKey = void 0, p.altKey = void 0, p.metaKey = void 0, p.page = void 0, p.client = void 0, p.delta = void 0, p.rect = void 0, p.x0 = void 0, p.y0 = void 0, p.t0 = void 0, p.dt = void 0, p.duration = void 0, p.clientX0 = void 0, p.clientY0 = void 0, p.velocity = void 0, p.speed = void 0, p.swipe = void 0, p.axes = void 0, p.preEnd = void 0, f = f || i.element;
          var m = i.interactable, b = (m && m.options || jn).deltaSource, A = Ue(m, f, c), E = l === "start", O = l === "end", R = E ? _(p) : i.prevEvent, C = E ? i.coords.start : O ? { page: R.page, client: R.client, timeStamp: i.coords.cur.timeStamp } : i.coords.cur;
          return p.page = L({}, C.page), p.client = L({}, C.client), p.rect = L({}, i.rect), p.timeStamp = C.timeStamp, O || (p.page.x -= A.x, p.page.y -= A.y, p.client.x -= A.x, p.client.y -= A.y), p.ctrlKey = s.ctrlKey, p.altKey = s.altKey, p.shiftKey = s.shiftKey, p.metaKey = s.metaKey, p.button = s.button, p.buttons = s.buttons, p.target = f, p.currentTarget = f, p.preEnd = h, p.type = g || c + (l || ""), p.interactable = m, p.t0 = E ? i.pointers[i.pointers.length - 1].downTime : R.t0, p.x0 = i.coords.start.page.x - A.x, p.y0 = i.coords.start.page.y - A.y, p.clientX0 = i.coords.start.client.x - A.x, p.clientY0 = i.coords.start.client.y - A.y, p.delta = E || O ? { x: 0, y: 0 } : { x: p[b].x - R[b].x, y: p[b].y - R[b].y }, p.dt = i.coords.delta.timeStamp, p.duration = p.timeStamp - p.t0, p.velocity = L({}, i.coords.velocity[b]), p.speed = qe(p.velocity.x, p.velocity.y), p.swipe = O || l === "inertiastart" ? p.getSwipe() : null, p;
        }
        return P(n, [{ key: "getSwipe", value: function() {
          var i = this._interaction;
          if (i.prevEvent.speed < 600 || this.timeStamp - i.prevEvent.timeStamp > 150) return null;
          var s = 180 * Math.atan2(i.prevEvent.velocityY, i.prevEvent.velocityX) / Math.PI;
          s < 0 && (s += 360);
          var c = 112.5 <= s && s < 247.5, l = 202.5 <= s && s < 337.5;
          return { up: l, down: !l && 22.5 <= s && s < 157.5, left: c, right: !c && (292.5 <= s || s < 67.5), angle: s, speed: i.prevEvent.speed, velocity: { x: i.prevEvent.velocityX, y: i.prevEvent.velocityY } };
        } }, { key: "preventDefault", value: function() {
        } }, { key: "stopImmediatePropagation", value: function() {
          this.immediatePropagationStopped = this.propagationStopped = !0;
        } }, { key: "stopPropagation", value: function() {
          this.propagationStopped = !0;
        } }]), n;
      }(ut);
      Object.defineProperties(Vt.prototype, { pageX: { get: function() {
        return this.page.x;
      }, set: function(t) {
        this.page.x = t;
      } }, pageY: { get: function() {
        return this.page.y;
      }, set: function(t) {
        this.page.y = t;
      } }, clientX: { get: function() {
        return this.client.x;
      }, set: function(t) {
        this.client.x = t;
      } }, clientY: { get: function() {
        return this.client.y;
      }, set: function(t) {
        this.client.y = t;
      } }, dx: { get: function() {
        return this.delta.x;
      }, set: function(t) {
        this.delta.x = t;
      } }, dy: { get: function() {
        return this.delta.y;
      }, set: function(t) {
        this.delta.y = t;
      } }, velocityX: { get: function() {
        return this.velocity.x;
      }, set: function(t) {
        this.velocity.x = t;
      } }, velocityY: { get: function() {
        return this.velocity.y;
      }, set: function(t) {
        this.velocity.y = t;
      } } });
      var ei = P(function t(e, n, i, s, c) {
        y(this, t), this.id = void 0, this.pointer = void 0, this.event = void 0, this.downTime = void 0, this.downTarget = void 0, this.id = e, this.pointer = n, this.event = i, this.downTime = s, this.downTarget = c;
      }), ti = function(t) {
        return t.interactable = "", t.element = "", t.prepared = "", t.pointerIsDown = "", t.pointerWasMoved = "", t._proxy = "", t;
      }({}), Gn = function(t) {
        return t.start = "", t.move = "", t.end = "", t.stop = "", t.interacting = "", t;
      }({}), ni = 0, ri = function() {
        function t(e) {
          var n = this, i = e.pointerType, s = e.scopeFire;
          y(this, t), this.interactable = null, this.element = null, this.rect = null, this._rects = void 0, this.edges = null, this._scopeFire = void 0, this.prepared = { name: null, axis: null, edges: null }, this.pointerType = void 0, this.pointers = [], this.downEvent = null, this.downPointer = {}, this._latestPointer = { pointer: null, event: null, eventTarget: null }, this.prevEvent = null, this.pointerIsDown = !1, this.pointerWasMoved = !1, this._interacting = !1, this._ending = !1, this._stopped = !0, this._proxy = void 0, this.simulation = null, this.doMove = He(function(p) {
            this.move(p);
          }, "The interaction.doMove() method has been renamed to interaction.move()"), this.coords = { start: { page: { x: 0, y: 0 }, client: { x: 0, y: 0 }, timeStamp: 0 }, prev: { page: { x: 0, y: 0 }, client: { x: 0, y: 0 }, timeStamp: 0 }, cur: { page: { x: 0, y: 0 }, client: { x: 0, y: 0 }, timeStamp: 0 }, delta: { page: { x: 0, y: 0 }, client: { x: 0, y: 0 }, timeStamp: 0 }, velocity: { page: { x: 0, y: 0 }, client: { x: 0, y: 0 }, timeStamp: 0 } }, this._id = ni++, this._scopeFire = s, this.pointerType = i;
          var c = this;
          this._proxy = {};
          var l = function(p) {
            Object.defineProperty(n._proxy, p, { get: function() {
              return c[p];
            } });
          };
          for (var f in ti) l(f);
          var h = function(p) {
            Object.defineProperty(n._proxy, p, { value: function() {
              return c[p].apply(c, arguments);
            } });
          };
          for (var g in Gn) h(g);
          this._scopeFire("interactions:new", { interaction: this });
        }
        return P(t, [{ key: "pointerMoveTolerance", get: function() {
          return 1;
        } }, { key: "pointerDown", value: function(e, n, i) {
          var s = this.updatePointer(e, n, i, !0), c = this.pointers[s];
          this._scopeFire("interactions:down", { pointer: e, event: n, eventTarget: i, pointerIndex: s, pointerInfo: c, type: "down", interaction: this });
        } }, { key: "start", value: function(e, n, i) {
          return !(this.interacting() || !this.pointerIsDown || this.pointers.length < (e.name === "gesture" ? 2 : 1) || !n.options[e.name].enabled) && (Nt(this.prepared, e), this.interactable = n, this.element = i, this.rect = n.getRect(i), this.edges = this.prepared.edges ? L({}, this.prepared.edges) : { left: !0, right: !0, top: !0, bottom: !0 }, this._stopped = !1, this._interacting = this._doPhase({ interaction: this, event: this.downEvent, phase: "start" }) && !this._stopped, this._interacting);
        } }, { key: "pointerMove", value: function(e, n, i) {
          this.simulation || this.modification && this.modification.endResult || this.updatePointer(e, n, i, !1);
          var s, c, l = this.coords.cur.page.x === this.coords.prev.page.x && this.coords.cur.page.y === this.coords.prev.page.y && this.coords.cur.client.x === this.coords.prev.client.x && this.coords.cur.client.y === this.coords.prev.client.y;
          this.pointerIsDown && !this.pointerWasMoved && (s = this.coords.cur.client.x - this.coords.start.client.x, c = this.coords.cur.client.y - this.coords.start.client.y, this.pointerWasMoved = qe(s, c) > this.pointerMoveTolerance);
          var f, h, g, p = this.getPointerIndex(e), m = { pointer: e, pointerIndex: p, pointerInfo: this.pointers[p], event: n, type: "move", eventTarget: i, dx: s, dy: c, duplicate: l, interaction: this };
          l || (f = this.coords.velocity, h = this.coords.delta, g = Math.max(h.timeStamp / 1e3, 1e-3), f.page.x = h.page.x / g, f.page.y = h.page.y / g, f.client.x = h.client.x / g, f.client.y = h.client.y / g, f.timeStamp = g), this._scopeFire("interactions:move", m), l || this.simulation || (this.interacting() && (m.type = null, this.move(m)), this.pointerWasMoved && at(this.coords.prev, this.coords.cur));
        } }, { key: "move", value: function(e) {
          e && e.event || yn(this.coords.delta), (e = L({ pointer: this._latestPointer.pointer, event: this._latestPointer.event, eventTarget: this._latestPointer.eventTarget, interaction: this }, e || {})).phase = "move", this._doPhase(e);
        } }, { key: "pointerUp", value: function(e, n, i, s) {
          var c = this.getPointerIndex(e);
          c === -1 && (c = this.updatePointer(e, n, i, !1));
          var l = /cancel$/i.test(n.type) ? "cancel" : "up";
          this._scopeFire("interactions:".concat(l), { pointer: e, pointerIndex: c, pointerInfo: this.pointers[c], event: n, eventTarget: i, type: l, curEventTarget: s, interaction: this }), this.simulation || this.end(n), this.removePointer(e, n);
        } }, { key: "documentBlur", value: function(e) {
          this.end(e), this._scopeFire("interactions:blur", { event: e, type: "blur", interaction: this });
        } }, { key: "end", value: function(e) {
          var n;
          this._ending = !0, e = e || this._latestPointer.event, this.interacting() && (n = this._doPhase({ event: e, interaction: this, phase: "end" })), this._ending = !1, n === !0 && this.stop();
        } }, { key: "currentAction", value: function() {
          return this._interacting ? this.prepared.name : null;
        } }, { key: "interacting", value: function() {
          return this._interacting;
        } }, { key: "stop", value: function() {
          this._scopeFire("interactions:stop", { interaction: this }), this.interactable = this.element = null, this._interacting = !1, this._stopped = !0, this.prepared.name = this.prevEvent = null;
        } }, { key: "getPointerIndex", value: function(e) {
          var n = We(e);
          return this.pointerType === "mouse" || this.pointerType === "pen" ? this.pointers.length - 1 : Ke(this.pointers, function(i) {
            return i.id === n;
          });
        } }, { key: "getPointerInfo", value: function(e) {
          return this.pointers[this.getPointerIndex(e)];
        } }, { key: "updatePointer", value: function(e, n, i, s) {
          var c, l, f, h = We(e), g = this.getPointerIndex(e), p = this.pointers[g];
          return s = s !== !1 && (s || /(down|start)$/i.test(n.type)), p ? p.pointer = e : (p = new ei(h, e, n, null, null), g = this.pointers.length, this.pointers.push(p)), Br(this.coords.cur, this.pointers.map(function(m) {
            return m.pointer;
          }), this._now()), c = this.coords.delta, l = this.coords.prev, f = this.coords.cur, c.page.x = f.page.x - l.page.x, c.page.y = f.page.y - l.page.y, c.client.x = f.client.x - l.client.x, c.client.y = f.client.y - l.client.y, c.timeStamp = f.timeStamp - l.timeStamp, s && (this.pointerIsDown = !0, p.downTime = this.coords.cur.timeStamp, p.downTarget = i, st(this.downPointer, e), this.interacting() || (at(this.coords.start, this.coords.cur), at(this.coords.prev, this.coords.cur), this.downEvent = n, this.pointerWasMoved = !1)), this._updateLatestPointer(e, n, i), this._scopeFire("interactions:update-pointer", { pointer: e, event: n, eventTarget: i, down: s, pointerInfo: p, pointerIndex: g, interaction: this }), g;
        } }, { key: "removePointer", value: function(e, n) {
          var i = this.getPointerIndex(e);
          if (i !== -1) {
            var s = this.pointers[i];
            this._scopeFire("interactions:remove-pointer", { pointer: e, event: n, eventTarget: null, pointerIndex: i, pointerInfo: s, interaction: this }), this.pointers.splice(i, 1), this.pointerIsDown = !1;
          }
        } }, { key: "_updateLatestPointer", value: function(e, n, i) {
          this._latestPointer.pointer = e, this._latestPointer.event = n, this._latestPointer.eventTarget = i;
        } }, { key: "destroy", value: function() {
          this._latestPointer.pointer = null, this._latestPointer.event = null, this._latestPointer.eventTarget = null;
        } }, { key: "_createPreparedEvent", value: function(e, n, i, s) {
          return new Vt(this, e, this.prepared.name, n, this.element, i, s);
        } }, { key: "_fireEvent", value: function(e) {
          var n;
          (n = this.interactable) == null || n.fire(e), (!this.prevEvent || e.timeStamp >= this.prevEvent.timeStamp) && (this.prevEvent = e);
        } }, { key: "_doPhase", value: function(e) {
          var n = e.event, i = e.phase, s = e.preEnd, c = e.type, l = this.rect;
          if (l && i === "move" && (ot(this.edges, l, this.coords.delta[this.interactable.options.deltaSource]), l.width = l.right - l.left, l.height = l.bottom - l.top), this._scopeFire("interactions:before-action-".concat(i), e) === !1) return !1;
          var f = e.iEvent = this._createPreparedEvent(n, i, s, c);
          return this._scopeFire("interactions:action-".concat(i), e), i === "start" && (this.prevEvent = f), this._fireEvent(f), this._scopeFire("interactions:after-action-".concat(i), e), !0;
        } }, { key: "_now", value: function() {
          return Date.now();
        } }]), t;
      }();
      function Vn(t) {
        Un(t.interaction);
      }
      function Un(t) {
        if (!function(n) {
          return !(!n.offset.pending.x && !n.offset.pending.y);
        }(t)) return !1;
        var e = t.offset.pending;
        return Ut(t.coords.cur, e), Ut(t.coords.delta, e), ot(t.edges, t.rect, e), e.x = 0, e.y = 0, !0;
      }
      function ii(t) {
        var e = t.x, n = t.y;
        this.offset.pending.x += e, this.offset.pending.y += n, this.offset.total.x += e, this.offset.total.y += n;
      }
      function Ut(t, e) {
        var n = t.page, i = t.client, s = e.x, c = e.y;
        n.x += s, n.y += c, i.x += s, i.y += c;
      }
      Gn.offsetBy = "";
      var oi = { id: "offset", before: ["modifiers", "pointer-events", "actions", "inertia"], install: function(t) {
        t.Interaction.prototype.offsetBy = ii;
      }, listeners: { "interactions:new": function(t) {
        t.interaction.offset = { total: { x: 0, y: 0 }, pending: { x: 0, y: 0 } };
      }, "interactions:update-pointer": function(t) {
        return function(e) {
          e.pointerIsDown && (Ut(e.coords.cur, e.offset.total), e.offset.pending.x = 0, e.offset.pending.y = 0);
        }(t.interaction);
      }, "interactions:before-action-start": Vn, "interactions:before-action-move": Vn, "interactions:before-action-end": function(t) {
        var e = t.interaction;
        if (Un(e)) return e.move({ offset: !0 }), e.end(), !1;
      }, "interactions:stop": function(t) {
        var e = t.interaction;
        e.offset.total.x = 0, e.offset.total.y = 0, e.offset.pending.x = 0, e.offset.pending.y = 0;
      } } }, qn = oi, si = function() {
        function t(e) {
          y(this, t), this.active = !1, this.isModified = !1, this.smoothEnd = !1, this.allowResume = !1, this.modification = void 0, this.modifierCount = 0, this.modifierArg = void 0, this.startCoords = void 0, this.t0 = 0, this.v0 = 0, this.te = 0, this.targetOffset = void 0, this.modifiedOffset = void 0, this.currentOffset = void 0, this.lambda_v0 = 0, this.one_ve_v0 = 0, this.timeout = void 0, this.interaction = void 0, this.interaction = e;
        }
        return P(t, [{ key: "start", value: function(e) {
          var n = this.interaction, i = pt(n);
          if (!i || !i.enabled) return !1;
          var s = n.coords.velocity.client, c = qe(s.x, s.y), l = this.modification || (this.modification = new Gt(n));
          if (l.copyFrom(n.modification), this.t0 = n._now(), this.allowResume = i.allowResume, this.v0 = c, this.currentOffset = { x: 0, y: 0 }, this.startCoords = n.coords.cur.page, this.modifierArg = l.fillArg({ pageCoords: this.startCoords, preEnd: !0, phase: "inertiastart" }), this.t0 - n.coords.cur.timeStamp < 50 && c > i.minSpeed && c > i.endSpeed) this.startInertia();
          else {
            if (l.result = l.setAll(this.modifierArg), !l.result.changed) return !1;
            this.startSmoothEnd();
          }
          return n.modification.result.rect = null, n.offsetBy(this.targetOffset), n._doPhase({ interaction: n, event: e, phase: "inertiastart" }), n.offsetBy({ x: -this.targetOffset.x, y: -this.targetOffset.y }), n.modification.result.rect = null, this.active = !0, n.simulation = this, !0;
        } }, { key: "startInertia", value: function() {
          var e = this, n = this.interaction.coords.velocity.client, i = pt(this.interaction), s = i.resistance, c = -Math.log(i.endSpeed / this.v0) / s;
          this.targetOffset = { x: (n.x - c) / s, y: (n.y - c) / s }, this.te = c, this.lambda_v0 = s / this.v0, this.one_ve_v0 = 1 - i.endSpeed / this.v0;
          var l = this.modification, f = this.modifierArg;
          f.pageCoords = { x: this.startCoords.x + this.targetOffset.x, y: this.startCoords.y + this.targetOffset.y }, l.result = l.setAll(f), l.result.changed && (this.isModified = !0, this.modifiedOffset = { x: this.targetOffset.x + l.result.delta.x, y: this.targetOffset.y + l.result.delta.y }), this.onNextFrame(function() {
            return e.inertiaTick();
          });
        } }, { key: "startSmoothEnd", value: function() {
          var e = this;
          this.smoothEnd = !0, this.isModified = !0, this.targetOffset = { x: this.modification.result.delta.x, y: this.modification.result.delta.y }, this.onNextFrame(function() {
            return e.smoothEndTick();
          });
        } }, { key: "onNextFrame", value: function(e) {
          var n = this;
          this.timeout = Ce.request(function() {
            n.active && e();
          });
        } }, { key: "inertiaTick", value: function() {
          var e, n, i, s, c, l, f, h = this, g = this.interaction, p = pt(g).resistance, m = (g._now() - this.t0) / 1e3;
          if (m < this.te) {
            var b, A = 1 - (Math.exp(-p * m) - this.lambda_v0) / this.one_ve_v0;
            this.isModified ? (e = 0, n = 0, i = this.targetOffset.x, s = this.targetOffset.y, c = this.modifiedOffset.x, l = this.modifiedOffset.y, b = { x: Wn(f = A, e, i, c), y: Wn(f, n, s, l) }) : b = { x: this.targetOffset.x * A, y: this.targetOffset.y * A };
            var E = { x: b.x - this.currentOffset.x, y: b.y - this.currentOffset.y };
            this.currentOffset.x += E.x, this.currentOffset.y += E.y, g.offsetBy(E), g.move(), this.onNextFrame(function() {
              return h.inertiaTick();
            });
          } else g.offsetBy({ x: this.modifiedOffset.x - this.currentOffset.x, y: this.modifiedOffset.y - this.currentOffset.y }), this.end();
        } }, { key: "smoothEndTick", value: function() {
          var e = this, n = this.interaction, i = n._now() - this.t0, s = pt(n).smoothEndDuration;
          if (i < s) {
            var c = { x: Kn(i, 0, this.targetOffset.x, s), y: Kn(i, 0, this.targetOffset.y, s) }, l = { x: c.x - this.currentOffset.x, y: c.y - this.currentOffset.y };
            this.currentOffset.x += l.x, this.currentOffset.y += l.y, n.offsetBy(l), n.move({ skipModifiers: this.modifierCount }), this.onNextFrame(function() {
              return e.smoothEndTick();
            });
          } else n.offsetBy({ x: this.targetOffset.x - this.currentOffset.x, y: this.targetOffset.y - this.currentOffset.y }), this.end();
        } }, { key: "resume", value: function(e) {
          var n = e.pointer, i = e.event, s = e.eventTarget, c = this.interaction;
          c.offsetBy({ x: -this.currentOffset.x, y: -this.currentOffset.y }), c.updatePointer(n, i, s, !0), c._doPhase({ interaction: c, event: i, phase: "resume" }), at(c.coords.prev, c.coords.cur), this.stop();
        } }, { key: "end", value: function() {
          this.interaction.move(), this.interaction.end(), this.stop();
        } }, { key: "stop", value: function() {
          this.active = this.smoothEnd = !1, this.interaction.simulation = null, Ce.cancel(this.timeout);
        } }]), t;
      }();
      function pt(t) {
        var e = t.interactable, n = t.prepared;
        return e && e.options && n.name && e.options[n.name].inertia;
      }
      var ai = { id: "inertia", before: ["modifiers", "actions"], install: function(t) {
        var e = t.defaults;
        t.usePlugin(qn), t.usePlugin(zn), t.actions.phases.inertiastart = !0, t.actions.phases.resume = !0, e.perAction.inertia = { enabled: !1, resistance: 10, minSpeed: 100, endSpeed: 10, allowResume: !0, smoothEndDuration: 300 };
      }, listeners: { "interactions:new": function(t) {
        var e = t.interaction;
        e.inertia = new si(e);
      }, "interactions:before-action-end": function(t) {
        var e = t.interaction, n = t.event;
        return (!e._interacting || e.simulation || !e.inertia.start(n)) && null;
      }, "interactions:down": function(t) {
        var e = t.interaction, n = t.eventTarget, i = e.inertia;
        if (i.active) for (var s = n; v.element(s); ) {
          if (s === e.element) {
            i.resume(t);
            break;
          }
          s = Y(s);
        }
      }, "interactions:stop": function(t) {
        var e = t.interaction.inertia;
        e.active && e.stop();
      }, "interactions:before-action-resume": function(t) {
        var e = t.interaction.modification;
        e.stop(t), e.start(t, t.interaction.coords.cur.page), e.applyToInteraction(t);
      }, "interactions:before-action-inertiastart": function(t) {
        return t.interaction.modification.setAndApply(t);
      }, "interactions:action-resume": Je, "interactions:action-inertiastart": Je, "interactions:after-action-inertiastart": function(t) {
        return t.interaction.modification.restoreInteractionCoords(t);
      }, "interactions:after-action-resume": function(t) {
        return t.interaction.modification.restoreInteractionCoords(t);
      } } };
      function Wn(t, e, n, i) {
        var s = 1 - t;
        return s * s * e + 2 * s * t * n + t * t * i;
      }
      function Kn(t, e, n, i) {
        return -n * (t /= i) * (t - 2) + e;
      }
      var ci = ai;
      function Zn(t, e) {
        for (var n = 0; n < e.length; n++) {
          var i = e[n];
          if (t.immediatePropagationStopped) break;
          i(t);
        }
      }
      var Hn = function() {
        function t(e) {
          y(this, t), this.options = void 0, this.types = {}, this.propagationStopped = !1, this.immediatePropagationStopped = !1, this.global = void 0, this.options = L({}, e || {});
        }
        return P(t, [{ key: "fire", value: function(e) {
          var n, i = this.global;
          (n = this.types[e.type]) && Zn(e, n), !e.propagationStopped && i && (n = i[e.type]) && Zn(e, n);
        } }, { key: "on", value: function(e, n) {
          var i = _e(e, n);
          for (e in i) this.types[e] = An(this.types[e] || [], i[e]);
        } }, { key: "off", value: function(e, n) {
          var i = _e(e, n);
          for (e in i) {
            var s = this.types[e];
            if (s && s.length) for (var c = 0, l = i[e]; c < l.length; c++) {
              var f = l[c], h = s.indexOf(f);
              h !== -1 && s.splice(h, 1);
            }
          }
        } }, { key: "getRect", value: function(e) {
          return null;
        } }]), t;
      }(), ui = function() {
        function t(e) {
          y(this, t), this.currentTarget = void 0, this.originalEvent = void 0, this.type = void 0, this.originalEvent = e, st(this, e);
        }
        return P(t, [{ key: "preventOriginalDefault", value: function() {
          this.originalEvent.preventDefault();
        } }, { key: "stopPropagation", value: function() {
          this.originalEvent.stopPropagation();
        } }, { key: "stopImmediatePropagation", value: function() {
          this.originalEvent.stopImmediatePropagation();
        } }]), t;
      }();
      function Qe(t) {
        return v.object(t) ? { capture: !!t.capture, passive: !!t.passive } : { capture: !!t, passive: !1 };
      }
      function dt(t, e) {
        return t === e || (typeof t == "boolean" ? !!e.capture === t && !e.passive : !!t.capture == !!e.capture && !!t.passive == !!e.passive);
      }
      var li = { id: "events", install: function(t) {
        var e, n = [], i = {}, s = [], c = { add: l, remove: f, addDelegate: function(p, m, b, A, E) {
          var O = Qe(E);
          if (!i[b]) {
            i[b] = [];
            for (var R = 0; R < s.length; R++) {
              var C = s[R];
              l(C, b, h), l(C, b, g, !0);
            }
          }
          var B = i[b], V = Ze(B, function(W) {
            return W.selector === p && W.context === m;
          });
          V || (V = { selector: p, context: m, listeners: [] }, B.push(V)), V.listeners.push({ func: A, options: O });
        }, removeDelegate: function(p, m, b, A, E) {
          var O, R = Qe(E), C = i[b], B = !1;
          if (C)
            for (O = C.length - 1; O >= 0; O--) {
              var V = C[O];
              if (V.selector === p && V.context === m) {
                for (var W = V.listeners, z = W.length - 1; z >= 0; z--) {
                  var U = W[z];
                  if (U.func === A && dt(U.options, R)) {
                    W.splice(z, 1), W.length || (C.splice(O, 1), f(m, b, h), f(m, b, g, !0)), B = !0;
                    break;
                  }
                }
                if (B) break;
              }
            }
        }, delegateListener: h, delegateUseCapture: g, delegatedEvents: i, documents: s, targets: n, supportsOptions: !1, supportsPassive: !1 };
        function l(p, m, b, A) {
          if (p.addEventListener) {
            var E = Qe(A), O = Ze(n, function(R) {
              return R.eventTarget === p;
            });
            O || (O = { eventTarget: p, events: {} }, n.push(O)), O.events[m] || (O.events[m] = []), Ze(O.events[m], function(R) {
              return R.func === b && dt(R.options, E);
            }) || (p.addEventListener(m, b, c.supportsOptions ? E : E.capture), O.events[m].push({ func: b, options: E }));
          }
        }
        function f(p, m, b, A) {
          if (p.addEventListener && p.removeEventListener) {
            var E = Ke(n, function(he) {
              return he.eventTarget === p;
            }), O = n[E];
            if (O && O.events) if (m !== "all") {
              var R = !1, C = O.events[m];
              if (C) {
                if (b === "all") {
                  for (var B = C.length - 1; B >= 0; B--) {
                    var V = C[B];
                    f(p, m, V.func, V.options);
                  }
                  return;
                }
                for (var W = Qe(A), z = 0; z < C.length; z++) {
                  var U = C[z];
                  if (U.func === b && dt(U.options, W)) {
                    p.removeEventListener(m, b, c.supportsOptions ? W : W.capture), C.splice(z, 1), C.length === 0 && (delete O.events[m], R = !0);
                    break;
                  }
                }
              }
              R && !Object.keys(O.events).length && n.splice(E, 1);
            } else for (m in O.events) O.events.hasOwnProperty(m) && f(p, m, "all");
          }
        }
        function h(p, m) {
          for (var b = Qe(m), A = new ui(p), E = i[p.type], O = kn(p)[0], R = O; v.element(R); ) {
            for (var C = 0; C < E.length; C++) {
              var B = E[C], V = B.selector, W = B.context;
              if (D(R, V) && k(W, O) && k(W, R)) {
                var z = B.listeners;
                A.currentTarget = R;
                for (var U = 0; U < z.length; U++) {
                  var he = z[U];
                  dt(he.options, b) && he.func(A);
                }
              }
            }
            R = Y(R);
          }
        }
        function g(p) {
          return h(p, !0);
        }
        return (e = t.document) == null || e.createElement("div").addEventListener("test", null, { get capture() {
          return c.supportsOptions = !0;
        }, get passive() {
          return c.supportsPassive = !0;
        } }), t.events = c, c;
      } }, qt = { methodOrder: ["simulationResume", "mouseOrPen", "hasPointer", "idle"], search: function(t) {
        for (var e = 0, n = qt.methodOrder; e < n.length; e++) {
          var i = n[e], s = qt[i](t);
          if (s) return s;
        }
        return null;
      }, simulationResume: function(t) {
        var e = t.pointerType, n = t.eventType, i = t.eventTarget, s = t.scope;
        if (!/down|start/i.test(n)) return null;
        for (var c = 0, l = s.interactions.list; c < l.length; c++) {
          var f = l[c], h = i;
          if (f.simulation && f.simulation.allowResume && f.pointerType === e) for (; h; ) {
            if (h === f.element) return f;
            h = Y(h);
          }
        }
        return null;
      }, mouseOrPen: function(t) {
        var e, n = t.pointerId, i = t.pointerType, s = t.eventType, c = t.scope;
        if (i !== "mouse" && i !== "pen") return null;
        for (var l = 0, f = c.interactions.list; l < f.length; l++) {
          var h = f[l];
          if (h.pointerType === i) {
            if (h.simulation && !Jn(h, n)) continue;
            if (h.interacting()) return h;
            e || (e = h);
          }
        }
        if (e) return e;
        for (var g = 0, p = c.interactions.list; g < p.length; g++) {
          var m = p[g];
          if (!(m.pointerType !== i || /down/i.test(s) && m.simulation)) return m;
        }
        return null;
      }, hasPointer: function(t) {
        for (var e = t.pointerId, n = 0, i = t.scope.interactions.list; n < i.length; n++) {
          var s = i[n];
          if (Jn(s, e)) return s;
        }
        return null;
      }, idle: function(t) {
        for (var e = t.pointerType, n = 0, i = t.scope.interactions.list; n < i.length; n++) {
          var s = i[n];
          if (s.pointers.length === 1) {
            var c = s.interactable;
            if (c && (!c.options.gesture || !c.options.gesture.enabled)) continue;
          } else if (s.pointers.length >= 2) continue;
          if (!s.interacting() && e === s.pointerType) return s;
        }
        return null;
      } };
      function Jn(t, e) {
        return t.pointers.some(function(n) {
          return n.id === e;
        });
      }
      var fi = qt, Wt = ["pointerDown", "pointerMove", "pointerUp", "updatePointer", "removePointer", "windowBlur"];
      function Qn(t, e) {
        return function(n) {
          var i = e.interactions.list, s = En(n), c = kn(n), l = c[0], f = c[1], h = [];
          if (/^touch/.test(n.type)) {
            e.prevTouchTime = e.now();
            for (var g = 0, p = n.changedTouches; g < p.length; g++) {
              var m = p[g], b = { pointer: m, pointerId: We(m), pointerType: s, eventType: n.type, eventTarget: l, curEventTarget: f, scope: e }, A = Xn(b);
              h.push([b.pointer, b.eventTarget, b.curEventTarget, A]);
            }
          } else {
            var E = !1;
            if (!x.supportsPointerEvent && /mouse/.test(n.type)) {
              for (var O = 0; O < i.length && !E; O++) E = i[O].pointerType !== "mouse" && i[O].pointerIsDown;
              E = E || e.now() - e.prevTouchTime < 500 || n.timeStamp === 0;
            }
            if (!E) {
              var R = { pointer: n, pointerId: We(n), pointerType: s, eventType: n.type, curEventTarget: f, eventTarget: l, scope: e }, C = Xn(R);
              h.push([R.pointer, R.eventTarget, R.curEventTarget, C]);
            }
          }
          for (var B = 0; B < h.length; B++) {
            var V = h[B], W = V[0], z = V[1], U = V[2];
            V[3][t](W, n, z, U);
          }
        };
      }
      function Xn(t) {
        var e = t.pointerType, n = t.scope, i = { interaction: fi.search(t), searchDetails: t };
        return n.fire("interactions:find", i), i.interaction || n.interactions.new({ pointerType: e });
      }
      function Kt(t, e) {
        var n = t.doc, i = t.scope, s = t.options, c = i.interactions.docEvents, l = i.events, f = l[e];
        for (var h in i.browser.isIOS && !s.events && (s.events = { passive: !1 }), l.delegatedEvents) f(n, h, l.delegateListener), f(n, h, l.delegateUseCapture, !0);
        for (var g = s && s.events, p = 0; p < c.length; p++) {
          var m = c[p];
          f(n, m.type, m.listener, g);
        }
      }
      var hi = { id: "core/interactions", install: function(t) {
        for (var e = {}, n = 0; n < Wt.length; n++) {
          var i = Wt[n];
          e[i] = Qn(i, t);
        }
        var s, c = x.pEventTypes;
        function l() {
          for (var f = 0, h = t.interactions.list; f < h.length; f++) {
            var g = h[f];
            if (g.pointerIsDown && g.pointerType === "touch" && !g._interacting) for (var p = function() {
              var A = b[m];
              t.documents.some(function(E) {
                return k(E.doc, A.downTarget);
              }) || g.removePointer(A.pointer, A.event);
            }, m = 0, b = g.pointers; m < b.length; m++) p();
          }
        }
        (s = ee.PointerEvent ? [{ type: c.down, listener: l }, { type: c.down, listener: e.pointerDown }, { type: c.move, listener: e.pointerMove }, { type: c.up, listener: e.pointerUp }, { type: c.cancel, listener: e.pointerUp }] : [{ type: "mousedown", listener: e.pointerDown }, { type: "mousemove", listener: e.pointerMove }, { type: "mouseup", listener: e.pointerUp }, { type: "touchstart", listener: l }, { type: "touchstart", listener: e.pointerDown }, { type: "touchmove", listener: e.pointerMove }, { type: "touchend", listener: e.pointerUp }, { type: "touchcancel", listener: e.pointerUp }]).push({ type: "blur", listener: function(f) {
          for (var h = 0, g = t.interactions.list; h < g.length; h++)
            g[h].documentBlur(f);
        } }), t.prevTouchTime = 0, t.Interaction = function(f) {
          q(g, f);
          var h = ne(g);
          function g() {
            return y(this, g), h.apply(this, arguments);
          }
          return P(g, [{ key: "pointerMoveTolerance", get: function() {
            return t.interactions.pointerMoveTolerance;
          }, set: function(p) {
            t.interactions.pointerMoveTolerance = p;
          } }, { key: "_now", value: function() {
            return t.now();
          } }]), g;
        }(ri), t.interactions = { list: [], new: function(f) {
          f.scopeFire = function(g, p) {
            return t.fire(g, p);
          };
          var h = new t.Interaction(f);
          return t.interactions.list.push(h), h;
        }, listeners: e, docEvents: s, pointerMoveTolerance: 1 }, t.usePlugin(Yn);
      }, listeners: { "scope:add-document": function(t) {
        return Kt(t, "add");
      }, "scope:remove-document": function(t) {
        return Kt(t, "remove");
      }, "interactable:unset": function(t, e) {
        for (var n = t.interactable, i = e.interactions.list.length - 1; i >= 0; i--) {
          var s = e.interactions.list[i];
          s.interactable === n && (s.stop(), e.fire("interactions:destroy", { interaction: s }), s.destroy(), e.interactions.list.length > 2 && e.interactions.list.splice(i, 1));
        }
      } }, onDocSignal: Kt, doOnInteractions: Qn, methodNames: Wt }, pi = hi, De = function(t) {
        return t[t.On = 0] = "On", t[t.Off = 1] = "Off", t;
      }(De || {}), di = function() {
        function t(e, n, i, s) {
          y(this, t), this.target = void 0, this.options = void 0, this._actions = void 0, this.events = new Hn(), this._context = void 0, this._win = void 0, this._doc = void 0, this._scopeEvents = void 0, this._actions = n.actions, this.target = e, this._context = n.context || i, this._win = S(gn(e) ? this._context : e), this._doc = this._win.document, this._scopeEvents = s, this.set(n);
        }
        return P(t, [{ key: "_defaults", get: function() {
          return { base: {}, perAction: {}, actions: {} };
        } }, { key: "setOnEvents", value: function(e, n) {
          return v.func(n.onstart) && this.on("".concat(e, "start"), n.onstart), v.func(n.onmove) && this.on("".concat(e, "move"), n.onmove), v.func(n.onend) && this.on("".concat(e, "end"), n.onend), v.func(n.oninertiastart) && this.on("".concat(e, "inertiastart"), n.oninertiastart), this;
        } }, { key: "updatePerActionListeners", value: function(e, n, i) {
          var s, c = this, l = (s = this._actions.map[e]) == null ? void 0 : s.filterEventType, f = function(h) {
            return (l == null || l(h)) && ft(h, c._actions);
          };
          (v.array(n) || v.object(n)) && this._onOff(De.Off, e, n, void 0, f), (v.array(i) || v.object(i)) && this._onOff(De.On, e, i, void 0, f);
        } }, { key: "setPerAction", value: function(e, n) {
          var i = this._defaults;
          for (var s in n) {
            var c = s, l = this.options[e], f = n[c];
            c === "listeners" && this.updatePerActionListeners(e, l.listeners, f), v.array(f) ? l[c] = Tn(f) : v.plainObject(f) ? (l[c] = L(l[c] || {}, ze(f)), v.object(i.perAction[c]) && "enabled" in i.perAction[c] && (l[c].enabled = f.enabled !== !1)) : v.bool(f) && v.object(i.perAction[c]) ? l[c].enabled = f : l[c] = f;
          }
        } }, { key: "getRect", value: function(e) {
          return e = e || (v.element(this.target) ? this.target : null), v.string(this.target) && (e = e || this._context.querySelector(this.target)), Oe(e);
        } }, { key: "rectChecker", value: function(e) {
          var n = this;
          return v.func(e) ? (this.getRect = function(i) {
            var s = L({}, e.apply(n, i));
            return "width" in s || (s.width = s.right - s.left, s.height = s.bottom - s.top), s;
          }, this) : e === null ? (delete this.getRect, this) : this.getRect;
        } }, { key: "_backCompatOption", value: function(e, n) {
          if (gn(n) || v.object(n)) {
            for (var i in this.options[e] = n, this._actions.map) this.options[i][e] = n;
            return this;
          }
          return this.options[e];
        } }, { key: "origin", value: function(e) {
          return this._backCompatOption("origin", e);
        } }, { key: "deltaSource", value: function(e) {
          return e === "page" || e === "client" ? (this.options.deltaSource = e, this) : this.options.deltaSource;
        } }, { key: "getAllElements", value: function() {
          var e = this.target;
          return v.string(e) ? Array.from(this._context.querySelectorAll(e)) : v.func(e) && e.getAllElements ? e.getAllElements() : v.element(e) ? [e] : [];
        } }, { key: "context", value: function() {
          return this._context;
        } }, { key: "inContext", value: function(e) {
          return this._context === e.ownerDocument || k(this._context, e);
        } }, { key: "testIgnoreAllow", value: function(e, n, i) {
          return !this.testIgnore(e.ignoreFrom, n, i) && this.testAllow(e.allowFrom, n, i);
        } }, { key: "testAllow", value: function(e, n, i) {
          return !e || !!v.element(i) && (v.string(e) ? ce(i, e, n) : !!v.element(e) && k(e, i));
        } }, { key: "testIgnore", value: function(e, n, i) {
          return !(!e || !v.element(i)) && (v.string(e) ? ce(i, e, n) : !!v.element(e) && k(e, i));
        } }, { key: "fire", value: function(e) {
          return this.events.fire(e), this;
        } }, { key: "_onOff", value: function(e, n, i, s, c) {
          v.object(n) && !v.array(n) && (s = i, i = null);
          var l = _e(n, i, c);
          for (var f in l) {
            f === "wheel" && (f = x.wheelEvent);
            for (var h = 0, g = l[f]; h < g.length; h++) {
              var p = g[h];
              ft(f, this._actions) ? this.events[e === De.On ? "on" : "off"](f, p) : v.string(this.target) ? this._scopeEvents[e === De.On ? "addDelegate" : "removeDelegate"](this.target, this._context, f, p, s) : this._scopeEvents[e === De.On ? "add" : "remove"](this.target, f, p, s);
            }
          }
          return this;
        } }, { key: "on", value: function(e, n, i) {
          return this._onOff(De.On, e, n, i);
        } }, { key: "off", value: function(e, n, i) {
          return this._onOff(De.Off, e, n, i);
        } }, { key: "set", value: function(e) {
          var n = this._defaults;
          for (var i in v.object(e) || (e = {}), this.options = ze(n.base), this._actions.methodDict) {
            var s = i, c = this._actions.methodDict[s];
            this.options[s] = {}, this.setPerAction(s, L(L({}, n.perAction), n.actions[s])), this[c](e[s]);
          }
          for (var l in e) l !== "getRect" ? v.func(this[l]) && this[l](e[l]) : this.rectChecker(e.getRect);
          return this;
        } }, { key: "unset", value: function() {
          if (v.string(this.target)) for (var e in this._scopeEvents.delegatedEvents) for (var n = this._scopeEvents.delegatedEvents[e], i = n.length - 1; i >= 0; i--) {
            var s = n[i], c = s.selector, l = s.context, f = s.listeners;
            c === this.target && l === this._context && n.splice(i, 1);
            for (var h = f.length - 1; h >= 0; h--) this._scopeEvents.removeDelegate(this.target, this._context, e, f[h][0], f[h][1]);
          }
          else this._scopeEvents.remove(this.target, "all");
        } }]), t;
      }(), gi = function() {
        function t(e) {
          var n = this;
          y(this, t), this.list = [], this.selectorMap = {}, this.scope = void 0, this.scope = e, e.addListeners({ "interactable:unset": function(i) {
            var s = i.interactable, c = s.target, l = v.string(c) ? n.selectorMap[c] : c[n.scope.id], f = Ke(l, function(h) {
              return h === s;
            });
            l.splice(f, 1);
          } });
        }
        return P(t, [{ key: "new", value: function(e, n) {
          n = L(n || {}, { actions: this.scope.actions });
          var i = new this.scope.Interactable(e, n, this.scope.document, this.scope.events);
          return this.scope.addDocument(i._doc), this.list.push(i), v.string(e) ? (this.selectorMap[e] || (this.selectorMap[e] = []), this.selectorMap[e].push(i)) : (i.target[this.scope.id] || Object.defineProperty(e, this.scope.id, { value: [], configurable: !0 }), e[this.scope.id].push(i)), this.scope.fire("interactable:new", { target: e, options: n, interactable: i, win: this.scope._win }), i;
        } }, { key: "getExisting", value: function(e, n) {
          var i = n && n.context || this.scope.document, s = v.string(e), c = s ? this.selectorMap[e] : e[this.scope.id];
          if (c) return Ze(c, function(l) {
            return l._context === i && (s || l.inContext(e));
          });
        } }, { key: "forEachMatch", value: function(e, n) {
          for (var i = 0, s = this.list; i < s.length; i++) {
            var c = s[i], l = void 0;
            if ((v.string(c.target) ? v.element(e) && D(e, c.target) : e === c.target) && c.inContext(e) && (l = n(c)), l !== void 0) return l;
          }
        } }]), t;
      }(), vi = function() {
        function t() {
          var e = this;
          y(this, t), this.id = "__interact_scope_".concat(Math.floor(100 * Math.random())), this.isInitialized = !1, this.listenerMaps = [], this.browser = x, this.defaults = ze(jn), this.Eventable = Hn, this.actions = { map: {}, phases: { start: !0, move: !0, end: !0 }, methodDict: {}, phaselessTypes: {} }, this.interactStatic = function(i) {
            var s = function c(l, f) {
              var h = i.interactables.getExisting(l, f);
              return h || ((h = i.interactables.new(l, f)).events.global = c.globalEvents), h;
            };
            return s.getPointerAverage = xn, s.getTouchBBox = Pt, s.getTouchDistance = Ct, s.getTouchAngle = Rt, s.getElementRect = Oe, s.getElementClientRect = Ee, s.matchesSelector = D, s.closest = I, s.globalEvents = {}, s.version = "1.10.27", s.scope = i, s.use = function(c, l) {
              return this.scope.usePlugin(c, l), this;
            }, s.isSet = function(c, l) {
              return !!this.scope.interactables.get(c, l && l.context);
            }, s.on = He(function(c, l, f) {
              if (v.string(c) && c.search(" ") !== -1 && (c = c.trim().split(/ +/)), v.array(c)) {
                for (var h = 0, g = c; h < g.length; h++) {
                  var p = g[h];
                  this.on(p, l, f);
                }
                return this;
              }
              if (v.object(c)) {
                for (var m in c) this.on(m, c[m], l);
                return this;
              }
              return ft(c, this.scope.actions) ? this.globalEvents[c] ? this.globalEvents[c].push(l) : this.globalEvents[c] = [l] : this.scope.events.add(this.scope.document, c, l, { options: f }), this;
            }, "The interact.on() method is being deprecated"), s.off = He(function(c, l, f) {
              if (v.string(c) && c.search(" ") !== -1 && (c = c.trim().split(/ +/)), v.array(c)) {
                for (var h = 0, g = c; h < g.length; h++) {
                  var p = g[h];
                  this.off(p, l, f);
                }
                return this;
              }
              if (v.object(c)) {
                for (var m in c) this.off(m, c[m], l);
                return this;
              }
              var b;
              return ft(c, this.scope.actions) ? c in this.globalEvents && (b = this.globalEvents[c].indexOf(l)) !== -1 && this.globalEvents[c].splice(b, 1) : this.scope.events.remove(this.scope.document, c, l, f), this;
            }, "The interact.off() method is being deprecated"), s.debug = function() {
              return this.scope;
            }, s.supportsTouch = function() {
              return x.supportsTouch;
            }, s.supportsPointerEvent = function() {
              return x.supportsPointerEvent;
            }, s.stop = function() {
              for (var c = 0, l = this.scope.interactions.list; c < l.length; c++) l[c].stop();
              return this;
            }, s.pointerMoveTolerance = function(c) {
              return v.number(c) ? (this.scope.interactions.pointerMoveTolerance = c, this) : this.scope.interactions.pointerMoveTolerance;
            }, s.addDocument = function(c, l) {
              this.scope.addDocument(c, l);
            }, s.removeDocument = function(c) {
              this.scope.removeDocument(c);
            }, s;
          }(this), this.InteractEvent = Vt, this.Interactable = void 0, this.interactables = new gi(this), this._win = void 0, this.document = void 0, this.window = void 0, this.documents = [], this._plugins = { list: [], map: {} }, this.onWindowUnload = function(i) {
            return e.removeDocument(i.target);
          };
          var n = this;
          this.Interactable = function(i) {
            q(c, i);
            var s = ne(c);
            function c() {
              return y(this, c), s.apply(this, arguments);
            }
            return P(c, [{ key: "_defaults", get: function() {
              return n.defaults;
            } }, { key: "set", value: function(l) {
              return re(J(c.prototype), "set", this).call(this, l), n.fire("interactable:set", { options: l, interactable: this }), this;
            } }, { key: "unset", value: function() {
              re(J(c.prototype), "unset", this).call(this);
              var l = n.interactables.list.indexOf(this);
              l < 0 || (n.interactables.list.splice(l, 1), n.fire("interactable:unset", { interactable: this }));
            } }]), c;
          }(di);
        }
        return P(t, [{ key: "addListeners", value: function(e, n) {
          this.listenerMaps.push({ id: n, map: e });
        } }, { key: "fire", value: function(e, n) {
          for (var i = 0, s = this.listenerMaps; i < s.length; i++) {
            var c = s[i].map[e];
            if (c && c(n, this, e) === !1) return !1;
          }
        } }, { key: "init", value: function(e) {
          return this.isInitialized ? this : function(n, i) {
            return n.isInitialized = !0, v.window(i) && ge(i), ee.init(i), x.init(i), Ce.init(i), n.window = i, n.document = i.document, n.usePlugin(pi), n.usePlugin(li), n;
          }(this, e);
        } }, { key: "pluginIsInstalled", value: function(e) {
          var n = e.id;
          return n ? !!this._plugins.map[n] : this._plugins.list.indexOf(e) !== -1;
        } }, { key: "usePlugin", value: function(e, n) {
          if (!this.isInitialized) return this;
          if (this.pluginIsInstalled(e)) return this;
          if (e.id && (this._plugins.map[e.id] = e), this._plugins.list.push(e), e.install && e.install(this, n), e.listeners && e.before) {
            for (var i = 0, s = this.listenerMaps.length, c = e.before.reduce(function(f, h) {
              return f[h] = !0, f[$n(h)] = !0, f;
            }, {}); i < s; i++) {
              var l = this.listenerMaps[i].id;
              if (l && (c[l] || c[$n(l)])) break;
            }
            this.listenerMaps.splice(i, 0, { id: e.id, map: e.listeners });
          } else e.listeners && this.listenerMaps.push({ id: e.id, map: e.listeners });
          return this;
        } }, { key: "addDocument", value: function(e, n) {
          if (this.getDocIndex(e) !== -1) return !1;
          var i = S(e);
          n = n ? L({}, n) : {}, this.documents.push({ doc: e, options: n }), this.events.documents.push(e), e !== this.document && this.events.add(i, "unload", this.onWindowUnload), this.fire("scope:add-document", { doc: e, window: i, scope: this, options: n });
        } }, { key: "removeDocument", value: function(e) {
          var n = this.getDocIndex(e), i = S(e), s = this.documents[n].options;
          this.events.remove(i, "unload", this.onWindowUnload), this.documents.splice(n, 1), this.events.documents.splice(n, 1), this.fire("scope:remove-document", { doc: e, window: i, scope: this, options: s });
        } }, { key: "getDocIndex", value: function(e) {
          for (var n = 0; n < this.documents.length; n++) if (this.documents[n].doc === e) return n;
          return -1;
        } }, { key: "getDocOptions", value: function(e) {
          var n = this.getDocIndex(e);
          return n === -1 ? null : this.documents[n].options;
        } }, { key: "now", value: function() {
          return (this.window.Date || Date).now();
        } }]), t;
      }();
      function $n(t) {
        return t && t.replace(/\/.*$/, "");
      }
      var er = new vi(), fe = er.interactStatic, mi = typeof globalThis < "u" ? globalThis : window;
      er.init(mi);
      var yi = Object.freeze({ __proto__: null, edgeTarget: function() {
      }, elements: function() {
      }, grid: function(t) {
        var e = [["x", "y"], ["left", "top"], ["right", "bottom"], ["width", "height"]].filter(function(i) {
          var s = i[0], c = i[1];
          return s in t || c in t;
        }), n = function(i, s) {
          for (var c = t.range, l = t.limits, f = l === void 0 ? { left: -1 / 0, right: 1 / 0, top: -1 / 0, bottom: 1 / 0 } : l, h = t.offset, g = h === void 0 ? { x: 0, y: 0 } : h, p = { range: c, grid: t, x: null, y: null }, m = 0; m < e.length; m++) {
            var b = e[m], A = b[0], E = b[1], O = Math.round((i - g.x) / t[A]), R = Math.round((s - g.y) / t[E]);
            p[A] = Math.max(f.left, Math.min(f.right, O * t[A] + g.x)), p[E] = Math.max(f.top, Math.min(f.bottom, R * t[E] + g.y));
          }
          return p;
        };
        return n.grid = t, n.coordFields = e, n;
      } }), bi = { id: "snappers", install: function(t) {
        var e = t.interactStatic;
        e.snappers = L(e.snappers || {}, yi), e.createSnapGrid = e.snappers.grid;
      } }, wi = bi, xi = { start: function(t) {
        var e = t.state, n = t.rect, i = t.edges, s = t.pageCoords, c = e.options, l = c.ratio, f = c.enabled, h = e.options, g = h.equalDelta, p = h.modifiers;
        l === "preserve" && (l = n.width / n.height), e.startCoords = L({}, s), e.startRect = L({}, n), e.ratio = l, e.equalDelta = g;
        var m = e.linkedEdges = { top: i.top || i.left && !i.bottom, left: i.left || i.top && !i.right, bottom: i.bottom || i.right && !i.top, right: i.right || i.bottom && !i.left };
        if (e.xIsPrimaryAxis = !(!i.left && !i.right), e.equalDelta) {
          var b = (m.left ? 1 : -1) * (m.top ? 1 : -1);
          e.edgeSign = { x: b, y: b };
        } else e.edgeSign = { x: m.left ? -1 : 1, y: m.top ? -1 : 1 };
        if (f !== !1 && L(i, m), p != null && p.length) {
          var A = new Gt(t.interaction);
          A.copyFrom(t.interaction.modification), A.prepareStates(p), e.subModification = A, A.startAll(a({}, t));
        }
      }, set: function(t) {
        var e = t.state, n = t.rect, i = t.coords, s = e.linkedEdges, c = L({}, i), l = e.equalDelta ? Ei : ki;
        if (L(t.edges, s), l(e, e.xIsPrimaryAxis, i, n), !e.subModification) return null;
        var f = L({}, n);
        ot(s, f, { x: i.x - c.x, y: i.y - c.y });
        var h = e.subModification.setAll(a(a({}, t), {}, { rect: f, edges: s, pageCoords: i, prevCoords: i, prevRect: f })), g = h.delta;
        return h.changed && (l(e, Math.abs(g.x) > Math.abs(g.y), h.coords, h.rect), L(i, h.coords)), h.eventProps;
      }, defaults: { ratio: "preserve", equalDelta: !1, modifiers: [], enabled: !1 } };
      function Ei(t, e, n) {
        var i = t.startCoords, s = t.edgeSign;
        e ? n.y = i.y + (n.x - i.x) * s.y : n.x = i.x + (n.y - i.y) * s.x;
      }
      function ki(t, e, n, i) {
        var s = t.startRect, c = t.startCoords, l = t.ratio, f = t.edgeSign;
        if (e) {
          var h = i.width / l;
          n.y = c.y + (h - s.height) * f.y;
        } else {
          var g = i.height * l;
          n.x = c.x + (g - s.width) * f.x;
        }
      }
      var Ai = Re(xi, "aspectRatio"), tr = function() {
      };
      tr._defaults = {};
      var gt = tr;
      function Ne(t, e, n) {
        return v.func(t) ? Ve(t, e.interactable, e.element, [n.x, n.y, e]) : Ve(t, e.interactable, e.element);
      }
      var vt = { start: function(t) {
        var e = t.rect, n = t.startOffset, i = t.state, s = t.interaction, c = t.pageCoords, l = i.options, f = l.elementRect, h = L({ left: 0, top: 0, right: 0, bottom: 0 }, l.offset || {});
        if (e && f) {
          var g = Ne(l.restriction, s, c);
          if (g) {
            var p = g.right - g.left - e.width, m = g.bottom - g.top - e.height;
            p < 0 && (h.left += p, h.right += p), m < 0 && (h.top += m, h.bottom += m);
          }
          h.left += n.left - e.width * f.left, h.top += n.top - e.height * f.top, h.right += n.right - e.width * (1 - f.right), h.bottom += n.bottom - e.height * (1 - f.bottom);
        }
        i.offset = h;
      }, set: function(t) {
        var e = t.coords, n = t.interaction, i = t.state, s = i.options, c = i.offset, l = Ne(s.restriction, n, e);
        if (l) {
          var f = function(h) {
            return !h || "left" in h && "top" in h || ((h = L({}, h)).left = h.x || 0, h.top = h.y || 0, h.right = h.right || h.left + h.width, h.bottom = h.bottom || h.top + h.height), h;
          }(l);
          e.x = Math.max(Math.min(f.right - c.right, e.x), f.left + c.left), e.y = Math.max(Math.min(f.bottom - c.bottom, e.y), f.top + c.top);
        }
      }, defaults: { restriction: null, elementRect: null, offset: null, endOnly: !1, enabled: !1 } }, Ti = Re(vt, "restrict"), nr = { top: 1 / 0, left: 1 / 0, bottom: -1 / 0, right: -1 / 0 }, rr = { top: -1 / 0, left: -1 / 0, bottom: 1 / 0, right: 1 / 0 };
      function ir(t, e) {
        for (var n = 0, i = ["top", "left", "bottom", "right"]; n < i.length; n++) {
          var s = i[n];
          s in t || (t[s] = e[s]);
        }
        return t;
      }
      var Xe = { noInner: nr, noOuter: rr, start: function(t) {
        var e, n = t.interaction, i = t.startOffset, s = t.state, c = s.options;
        c && (e = it(Ne(c.offset, n, n.coords.start.page))), e = e || { x: 0, y: 0 }, s.offset = { top: e.y + i.top, left: e.x + i.left, bottom: e.y - i.bottom, right: e.x - i.right };
      }, set: function(t) {
        var e = t.coords, n = t.edges, i = t.interaction, s = t.state, c = s.offset, l = s.options;
        if (n) {
          var f = L({}, e), h = Ne(l.inner, i, f) || {}, g = Ne(l.outer, i, f) || {};
          ir(h, nr), ir(g, rr), n.top ? e.y = Math.min(Math.max(g.top + c.top, f.y), h.top + c.top) : n.bottom && (e.y = Math.max(Math.min(g.bottom + c.bottom, f.y), h.bottom + c.bottom)), n.left ? e.x = Math.min(Math.max(g.left + c.left, f.x), h.left + c.left) : n.right && (e.x = Math.max(Math.min(g.right + c.right, f.x), h.right + c.right));
        }
      }, defaults: { inner: null, outer: null, offset: null, endOnly: !1, enabled: !1 } }, Si = Re(Xe, "restrictEdges"), Oi = L({ get elementRect() {
        return { top: 0, left: 0, bottom: 1, right: 1 };
      }, set elementRect(t) {
      } }, vt.defaults), Mi = Re({ start: vt.start, set: vt.set, defaults: Oi }, "restrictRect"), Ii = { width: -1 / 0, height: -1 / 0 }, Pi = { width: 1 / 0, height: 1 / 0 }, Ci = Re({ start: function(t) {
        return Xe.start(t);
      }, set: function(t) {
        var e = t.interaction, n = t.state, i = t.rect, s = t.edges, c = n.options;
        if (s) {
          var l = Mt(Ne(c.min, e, t.coords)) || Ii, f = Mt(Ne(c.max, e, t.coords)) || Pi;
          n.options = { endOnly: c.endOnly, inner: L({}, Xe.noInner), outer: L({}, Xe.noOuter) }, s.top ? (n.options.inner.top = i.bottom - l.height, n.options.outer.top = i.bottom - f.height) : s.bottom && (n.options.inner.bottom = i.top + l.height, n.options.outer.bottom = i.top + f.height), s.left ? (n.options.inner.left = i.right - l.width, n.options.outer.left = i.right - f.width) : s.right && (n.options.inner.right = i.left + l.width, n.options.outer.right = i.left + f.width), Xe.set(t), n.options = c;
        }
      }, defaults: { min: null, max: null, endOnly: !1, enabled: !1 } }, "restrictSize"), Zt = { start: function(t) {
        var e, n = t.interaction, i = t.interactable, s = t.element, c = t.rect, l = t.state, f = t.startOffset, h = l.options, g = h.offsetWithOrigin ? function(b) {
          var A = b.interaction.element, E = it(Ve(b.state.options.origin, null, null, [A])), O = E || Ue(b.interactable, A, b.interaction.prepared.name);
          return O;
        }(t) : { x: 0, y: 0 };
        if (h.offset === "startCoords") e = { x: n.coords.start.page.x, y: n.coords.start.page.y };
        else {
          var p = Ve(h.offset, i, s, [n]);
          (e = it(p) || { x: 0, y: 0 }).x += g.x, e.y += g.y;
        }
        var m = h.relativePoints;
        l.offsets = c && m && m.length ? m.map(function(b, A) {
          return { index: A, relativePoint: b, x: f.left - c.width * b.x + e.x, y: f.top - c.height * b.y + e.y };
        }) : [{ index: 0, relativePoint: null, x: e.x, y: e.y }];
      }, set: function(t) {
        var e = t.interaction, n = t.coords, i = t.state, s = i.options, c = i.offsets, l = Ue(e.interactable, e.element, e.prepared.name), f = L({}, n), h = [];
        s.offsetWithOrigin || (f.x -= l.x, f.y -= l.y);
        for (var g = 0, p = c; g < p.length; g++) for (var m = p[g], b = f.x - m.x, A = f.y - m.y, E = 0, O = s.targets.length; E < O; E++) {
          var R = s.targets[E], C = void 0;
          (C = v.func(R) ? R(b, A, e._proxy, m, E) : R) && h.push({ x: (v.number(C.x) ? C.x : b) + m.x, y: (v.number(C.y) ? C.y : A) + m.y, range: v.number(C.range) ? C.range : s.range, source: R, index: E, offset: m });
        }
        for (var B = { target: null, inRange: !1, distance: 0, range: 0, delta: { x: 0, y: 0 } }, V = 0; V < h.length; V++) {
          var W = h[V], z = W.range, U = W.x - f.x, he = W.y - f.y, $ = qe(U, he), me = $ <= z;
          z === 1 / 0 && B.inRange && B.range !== 1 / 0 && (me = !1), B.target && !(me ? B.inRange && z !== 1 / 0 ? $ / z < B.distance / B.range : z === 1 / 0 && B.range !== 1 / 0 || $ < B.distance : !B.inRange && $ < B.distance) || (B.target = W, B.distance = $, B.range = z, B.inRange = me, B.delta.x = U, B.delta.y = he);
        }
        return B.inRange && (n.x = B.target.x, n.y = B.target.y), i.closest = B, B;
      }, defaults: { range: 1 / 0, targets: null, offset: null, offsetWithOrigin: !0, origin: null, relativePoints: null, endOnly: !1, enabled: !1 } }, Ri = Re(Zt, "snap"), mt = { start: function(t) {
        var e = t.state, n = t.edges, i = e.options;
        if (!n) return null;
        t.state = { options: { targets: null, relativePoints: [{ x: n.left ? 0 : 1, y: n.top ? 0 : 1 }], offset: i.offset || "self", origin: { x: 0, y: 0 }, range: i.range } }, e.targetFields = e.targetFields || [["width", "height"], ["x", "y"]], Zt.start(t), e.offsets = t.state.offsets, t.state = e;
      }, set: function(t) {
        var e = t.interaction, n = t.state, i = t.coords, s = n.options, c = n.offsets, l = { x: i.x - c[0].x, y: i.y - c[0].y };
        n.options = L({}, s), n.options.targets = [];
        for (var f = 0, h = s.targets || []; f < h.length; f++) {
          var g = h[f], p = void 0;
          if (p = v.func(g) ? g(l.x, l.y, e) : g) {
            for (var m = 0, b = n.targetFields; m < b.length; m++) {
              var A = b[m], E = A[0], O = A[1];
              if (E in p || O in p) {
                p.x = p[E], p.y = p[O];
                break;
              }
            }
            n.options.targets.push(p);
          }
        }
        var R = Zt.set(t);
        return n.options = s, R;
      }, defaults: { range: 1 / 0, targets: null, offset: null, endOnly: !1, enabled: !1 } }, Di = Re(mt, "snapSize"), Ht = { aspectRatio: Ai, restrictEdges: Si, restrict: Ti, restrictRect: Mi, restrictSize: Ci, snapEdges: Re({ start: function(t) {
        var e = t.edges;
        return e ? (t.state.targetFields = t.state.targetFields || [[e.left ? "left" : "right", e.top ? "top" : "bottom"]], mt.start(t)) : null;
      }, set: mt.set, defaults: L(ze(mt.defaults), { targets: void 0, range: void 0, offset: { x: 0, y: 0 } }) }, "snapEdges"), snap: Ri, snapSize: Di, spring: gt, avoid: gt, transform: gt, rubberband: gt }, Bi = { id: "modifiers", install: function(t) {
        var e = t.interactStatic;
        for (var n in t.usePlugin(zn), t.usePlugin(wi), e.modifiers = Ht, Ht) {
          var i = Ht[n], s = i._defaults, c = i._methods;
          s._methods = c, t.defaults.perAction[n] = s;
        }
      } }, Li = Bi, or = function(t) {
        q(n, t);
        var e = ne(n);
        function n(i, s, c, l, f, h) {
          var g;
          if (y(this, n), st(_(g = e.call(this, f)), c), c !== s && st(_(g), s), g.timeStamp = h, g.originalEvent = c, g.type = i, g.pointerId = We(s), g.pointerType = En(s), g.target = l, g.currentTarget = null, i === "tap") {
            var p = f.getPointerIndex(s);
            g.dt = g.timeStamp - f.pointers[p].downTime;
            var m = g.timeStamp - f.tapTime;
            g.double = !!f.prevTap && f.prevTap.type !== "doubletap" && f.prevTap.target === g.target && m < 500;
          } else i === "doubletap" && (g.dt = s.timeStamp - f.tapTime, g.double = !0);
          return g;
        }
        return P(n, [{ key: "_subtractOrigin", value: function(i) {
          var s = i.x, c = i.y;
          return this.pageX -= s, this.pageY -= c, this.clientX -= s, this.clientY -= c, this;
        } }, { key: "_addOrigin", value: function(i) {
          var s = i.x, c = i.y;
          return this.pageX += s, this.pageY += c, this.clientX += s, this.clientY += c, this;
        } }, { key: "preventDefault", value: function() {
          this.originalEvent.preventDefault();
        } }]), n;
      }(ut), $e = { id: "pointer-events/base", before: ["inertia", "modifiers", "auto-start", "actions"], install: function(t) {
        t.pointerEvents = $e, t.defaults.actions.pointerEvents = $e.defaults, L(t.actions.phaselessTypes, $e.types);
      }, listeners: { "interactions:new": function(t) {
        var e = t.interaction;
        e.prevTap = null, e.tapTime = 0;
      }, "interactions:update-pointer": function(t) {
        var e = t.down, n = t.pointerInfo;
        !e && n.hold || (n.hold = { duration: 1 / 0, timeout: null });
      }, "interactions:move": function(t, e) {
        var n = t.interaction, i = t.pointer, s = t.event, c = t.eventTarget;
        t.duplicate || n.pointerIsDown && !n.pointerWasMoved || (n.pointerIsDown && Jt(t), Be({ interaction: n, pointer: i, event: s, eventTarget: c, type: "move" }, e));
      }, "interactions:down": function(t, e) {
        (function(n, i) {
          for (var s = n.interaction, c = n.pointer, l = n.event, f = n.eventTarget, h = n.pointerIndex, g = s.pointers[h].hold, p = ke(f), m = { interaction: s, pointer: c, event: l, eventTarget: f, type: "hold", targets: [], path: p, node: null }, b = 0; b < p.length; b++) {
            var A = p[b];
            m.node = A, i.fire("pointerEvents:collect-targets", m);
          }
          if (m.targets.length) {
            for (var E = 1 / 0, O = 0, R = m.targets; O < R.length; O++) {
              var C = R[O].eventable.options.holdDuration;
              C < E && (E = C);
            }
            g.duration = E, g.timeout = setTimeout(function() {
              Be({ interaction: s, eventTarget: f, pointer: c, event: l, type: "hold" }, i);
            }, E);
          }
        })(t, e), Be(t, e);
      }, "interactions:up": function(t, e) {
        Jt(t), Be(t, e), function(n, i) {
          var s = n.interaction, c = n.pointer, l = n.event, f = n.eventTarget;
          s.pointerWasMoved || Be({ interaction: s, eventTarget: f, pointer: c, event: l, type: "tap" }, i);
        }(t, e);
      }, "interactions:cancel": function(t, e) {
        Jt(t), Be(t, e);
      } }, PointerEvent: or, fire: Be, collectEventTargets: sr, defaults: { holdDuration: 600, ignoreFrom: null, allowFrom: null, origin: { x: 0, y: 0 } }, types: { down: !0, move: !0, up: !0, cancel: !0, tap: !0, doubletap: !0, hold: !0 } };
      function Be(t, e) {
        var n = t.interaction, i = t.pointer, s = t.event, c = t.eventTarget, l = t.type, f = t.targets, h = f === void 0 ? sr(t, e) : f, g = new or(l, i, s, c, n, e.now());
        e.fire("pointerEvents:new", { pointerEvent: g });
        for (var p = { interaction: n, pointer: i, event: s, eventTarget: c, targets: h, type: l, pointerEvent: g }, m = 0; m < h.length; m++) {
          var b = h[m];
          for (var A in b.props || {}) g[A] = b.props[A];
          var E = Ue(b.eventable, b.node);
          if (g._subtractOrigin(E), g.eventable = b.eventable, g.currentTarget = b.node, b.eventable.fire(g), g._addOrigin(E), g.immediatePropagationStopped || g.propagationStopped && m + 1 < h.length && h[m + 1].node !== g.currentTarget) break;
        }
        if (e.fire("pointerEvents:fired", p), l === "tap") {
          var O = g.double ? Be({ interaction: n, pointer: i, event: s, eventTarget: c, type: "doubletap" }, e) : g;
          n.prevTap = O, n.tapTime = O.timeStamp;
        }
        return g;
      }
      function sr(t, e) {
        var n = t.interaction, i = t.pointer, s = t.event, c = t.eventTarget, l = t.type, f = n.getPointerIndex(i), h = n.pointers[f];
        if (l === "tap" && (n.pointerWasMoved || !h || h.downTarget !== c)) return [];
        for (var g = ke(c), p = { interaction: n, pointer: i, event: s, eventTarget: c, type: l, path: g, targets: [], node: null }, m = 0; m < g.length; m++) {
          var b = g[m];
          p.node = b, e.fire("pointerEvents:collect-targets", p);
        }
        return l === "hold" && (p.targets = p.targets.filter(function(A) {
          var E, O;
          return A.eventable.options.holdDuration === ((E = n.pointers[f]) == null || (O = E.hold) == null ? void 0 : O.duration);
        })), p.targets;
      }
      function Jt(t) {
        var e = t.interaction, n = t.pointerIndex, i = e.pointers[n].hold;
        i && i.timeout && (clearTimeout(i.timeout), i.timeout = null);
      }
      var _i = Object.freeze({ __proto__: null, default: $e });
      function Fi(t) {
        var e = t.interaction;
        e.holdIntervalHandle && (clearInterval(e.holdIntervalHandle), e.holdIntervalHandle = null);
      }
      var Ni = { id: "pointer-events/holdRepeat", install: function(t) {
        t.usePlugin($e);
        var e = t.pointerEvents;
        e.defaults.holdRepeatInterval = 0, e.types.holdrepeat = t.actions.phaselessTypes.holdrepeat = !0;
      }, listeners: ["move", "up", "cancel", "endall"].reduce(function(t, e) {
        return t["pointerEvents:".concat(e)] = Fi, t;
      }, { "pointerEvents:new": function(t) {
        var e = t.pointerEvent;
        e.type === "hold" && (e.count = (e.count || 0) + 1);
      }, "pointerEvents:fired": function(t, e) {
        var n = t.interaction, i = t.pointerEvent, s = t.eventTarget, c = t.targets;
        if (i.type === "hold" && c.length) {
          var l = c[0].eventable.options.holdRepeatInterval;
          l <= 0 || (n.holdIntervalHandle = setTimeout(function() {
            e.pointerEvents.fire({ interaction: n, eventTarget: s, type: "hold", pointer: i, event: i }, e);
          }, l));
        }
      } }) }, Yi = Ni, zi = { id: "pointer-events/interactableTargets", install: function(t) {
        var e = t.Interactable;
        e.prototype.pointerEvents = function(i) {
          return L(this.events.options, i), this;
        };
        var n = e.prototype._backCompatOption;
        e.prototype._backCompatOption = function(i, s) {
          var c = n.call(this, i, s);
          return c === this && (this.events.options[i] = s), c;
        };
      }, listeners: { "pointerEvents:collect-targets": function(t, e) {
        var n = t.targets, i = t.node, s = t.type, c = t.eventTarget;
        e.interactables.forEachMatch(i, function(l) {
          var f = l.events, h = f.options;
          f.types[s] && f.types[s].length && l.testIgnoreAllow(h, i, c) && n.push({ node: i, eventable: f, props: { interactable: l } });
        });
      }, "interactable:new": function(t) {
        var e = t.interactable;
        e.events.getRect = function(n) {
          return e.getRect(n);
        };
      }, "interactable:set": function(t, e) {
        var n = t.interactable, i = t.options;
        L(n.events.options, e.pointerEvents.defaults), L(n.events.options, i.pointerEvents || {});
      } } }, ji = zi, Gi = { id: "pointer-events", install: function(t) {
        t.usePlugin(_i), t.usePlugin(Yi), t.usePlugin(ji);
      } }, Vi = Gi, Ui = { id: "reflow", install: function(t) {
        var e = t.Interactable;
        t.actions.phases.reflow = !0, e.prototype.reflow = function(n) {
          return function(i, s, c) {
            for (var l = i.getAllElements(), f = c.window.Promise, h = f ? [] : null, g = function() {
              var m = l[p], b = i.getRect(m);
              if (!b) return 1;
              var A, E = Ze(c.interactions.list, function(C) {
                return C.interacting() && C.interactable === i && C.element === m && C.prepared.name === s.name;
              });
              if (E) E.move(), h && (A = E._reflowPromise || new f(function(C) {
                E._reflowResolve = C;
              }));
              else {
                var O = Mt(b), R = /* @__PURE__ */ function(C) {
                  return { coords: C, get page() {
                    return this.coords.page;
                  }, get client() {
                    return this.coords.client;
                  }, get timeStamp() {
                    return this.coords.timeStamp;
                  }, get pageX() {
                    return this.coords.page.x;
                  }, get pageY() {
                    return this.coords.page.y;
                  }, get clientX() {
                    return this.coords.client.x;
                  }, get clientY() {
                    return this.coords.client.y;
                  }, get pointerId() {
                    return this.coords.pointerId;
                  }, get target() {
                    return this.coords.target;
                  }, get type() {
                    return this.coords.type;
                  }, get pointerType() {
                    return this.coords.pointerType;
                  }, get buttons() {
                    return this.coords.buttons;
                  }, preventDefault: function() {
                  } };
                }({ page: { x: O.x, y: O.y }, client: { x: O.x, y: O.y }, timeStamp: c.now() });
                A = function(C, B, V, W, z) {
                  var U = C.interactions.new({ pointerType: "reflow" }), he = { interaction: U, event: z, pointer: z, eventTarget: V, phase: "reflow" };
                  U.interactable = B, U.element = V, U.prevEvent = z, U.updatePointer(z, z, V, !0), yn(U.coords.delta), Nt(U.prepared, W), U._doPhase(he);
                  var $ = C.window, me = $.Promise, we = me ? new me(function(Pe) {
                    U._reflowResolve = Pe;
                  }) : void 0;
                  return U._reflowPromise = we, U.start(W, B, V), U._interacting ? (U.move(he), U.end(z)) : (U.stop(), U._reflowResolve()), U.removePointer(z, z), we;
                }(c, i, m, s, R);
              }
              h && h.push(A);
            }, p = 0; p < l.length && !g(); p++) ;
            return h && f.all(h).then(function() {
              return i;
            });
          }(this, n, t);
        };
      }, listeners: { "interactions:stop": function(t, e) {
        var n = t.interaction;
        n.pointerType === "reflow" && (n._reflowResolve && n._reflowResolve(), function(i, s) {
          i.splice(i.indexOf(s), 1);
        }(e.interactions.list, n));
      } } }, qi = Ui;
      if (fe.use(Yn), fe.use(qn), fe.use(Vi), fe.use(ci), fe.use(Li), fe.use(Jr), fe.use(Yr), fe.use(jr), fe.use(qi), fe.default = fe, d(u) === "object" && u) try {
        u.exports = fe;
      } catch {
      }
      return fe.default = fe, fe;
    });
  }(rt, rt.exports)), rt.exports;
}
var Xo = /* @__PURE__ */ Qo();
const vr = /* @__PURE__ */ Qi(Xo), $o = (u, r) => {
  document.body.insertAdjacentHTML("beforeend", `
        <div class="agent-sdk-floating-button" id="agent-sdk-floating-button">
            <div class="agent-sdk-unread-count" id="agent-sdk-unread-count"></div>
            <img alt="" draggable="false"/>
        </div>
    `);
  const a = document.getElementById("agent-sdk-floating-button");
  if (!a) return;
  const d = a.querySelector("img");
  if (!d) return;
  d.alt = r.name, d.addEventListener("error", () => {
    d.dataset.fallback !== "true" && (d.dataset.fallback = "true", d.src = dr);
  }), r.avatar || (d.dataset.fallback = "true"), d.src = r.avatar ?? dr;
  const y = document.getElementById("agent-sdk-ui-iframe");
  if (!y) return;
  const w = document.getElementById("agent-sdk-floating-reminder");
  if (!w) return;
  a.style.right = `${-a.offsetWidth / 2}px`, a.style.bottom = `${u.options?.bottom ? u.options.bottom : 20}px`;
  let P = null;
  const F = () => {
    P && clearTimeout(P), P = setTimeout(() => {
      u.hideButton(), P = null;
    }, 5e3);
  };
  a.addEventListener("click", (H) => {
    if (!H.target) return;
    const ne = document.getElementById("agent-sdk-ui-iframe");
    if (!ne) return;
    const re = document.getElementById("agent-sdk-floating-reminder");
    re && (a.classList.contains("clicked") ? (re.style.display = "none", ne.style.display === "none" ? (u.showIframe(), clearTimeout(P)) : u.hideIframe()) : F(), u.showButton());
  });
  let q = null;
  const J = () => {
    q && q.unset(), q = vr("#agent-sdk-floating-button").draggable({
      enabled: u.options?.draggable ? u.options.draggable : !1,
      modifiers: [
        vr.modifiers.restrictRect({
          restriction: "parent",
          endOnly: !0
        })
      ],
      listeners: {
        start() {
          a.style.pointerEvents = "none", clearTimeout(P);
        },
        move(H) {
          requestAnimationFrame(() => {
            if (w.style.display === "flex" || y.style.display === "block" || !a.classList.contains("clicked")) return;
            const _ = H.target, ne = parseFloat(_.style.right) || 0, re = parseFloat(_.style.bottom) || 0, ie = ne - H.dx, X = re - H.dy;
            _.style.right = `${ie}px`, _.style.bottom = `${X}px`, _.setAttribute("data-right", ie), _.setAttribute("data-bottom", X);
          });
        },
        end(H) {
          const _ = H.target, ne = parseFloat(_.style.right) || 0, re = parseFloat(_.style.bottom) || 0, ie = window.innerWidth, X = _.offsetWidth;
          ie - ne - X / 2 < ie / 2 ? (_.style.right = `${ie - X / 2}px`, _.style.left = "auto") : (_.style.right = `${-X / 2}px`, _.style.left = "auto"), _.setAttribute("data-right", parseFloat(_.style.right)), _.setAttribute("data-bottom", re), a.style.pointerEvents = "auto", u.showButton(!1), F();
        }
      }
    });
  };
  u.options?.draggable && u.options.draggable && J();
}, es = (u) => {
  const r = `
<iframe src="${u.options.uiIframeSrc}" class="agent-sdk-floating-iframe" id="agent-sdk-ui-iframe" allow="clipboard-write" style="display: none"></iframe>
`;
  document.body.insertAdjacentHTML("beforeend", r);
  const o = document.getElementById("agent-sdk-ui-iframe");
  o && (u.getDeviceType() === "PC" ? (o.style.borderRadius = "16px", o.style.boxShadow = "0 3px 6px -4px rgba(0, 0, 0, 0.12), 0 6px 16px 0 rgba(0, 0, 0, 0.08), 0 9px 28px 8px rgba(0, 0, 0, 0.05)", o.style.zIndex = "2000", o.style.bottom = u.options?.bottom ? `${u.options.bottom}px` : "20px", o.style.right = u.options?.right ? `${u.options.right + 70}px` : "90px", o.style.width = "480px", o.style.height = "80vh") : u.getDeviceType() === "H5" && (o.style.zIndex = "10000", o.style.bottom = "0", o.style.right = "0", o.style.width = "100%", o.style.height = "100%"));
}, ts = (u) => {
  document.body.insertAdjacentHTML("beforeend", `
<div class="agent-sdk-floating-reminder" id="agent-sdk-floating-reminder">
    <div class="title-container">
        <div class="title"></div>
        <svg class="close" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18" fill="none">
            <path d="M14.9397 3.0603L3.0603 14.9397M3.0603 3.0603L14.9397 14.9397" stroke="#B2B8FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </div>
    <div class="content"></div>
    <button></button>
</div>
`);
  const o = document.getElementById("agent-sdk-floating-reminder");
  if (!o) return;
  u.getDeviceType() === "PC" ? (o.style.right = u.options?.right ? `${u.options.right + 70}px` : "90px", o.style.bottom = u.options?.bottom ? `${u.options.bottom}px` : "20px", o.style.maxWidth = "400px") : u.getDeviceType() === "H5" && (o.style.right = u.options?.right ? `${u.options.right}px` : "20px", o.style.bottom = u.options?.bottom ? `${u.options.bottom + 70}px` : "90px", o.style.maxWidth = "278px");
  const a = document.querySelector(".agent-sdk-floating-reminder .close");
  a && a.addEventListener("click", () => {
    u.hideReminder();
  });
}, ns = "小知老师";
function rs(u) {
  return {
    name: (typeof u.assistantName == "string" ? u.assistantName.trim() : "") || ns,
    avatar: is(u.assistantAvatar)
  };
}
function is(u) {
  if (typeof u != "string" || !u.trim())
    return null;
  try {
    const r = new URL(u.trim());
    return r.protocol !== "http:" && r.protocol !== "https:" ? null : r.toString();
  } catch {
    return null;
  }
}
class ss {
  options;
  bellhop;
  signalClient;
  signalServerUrl = "wss://ai-signal.edusoho.net";
  shortcutList = [];
  events = /* @__PURE__ */ new Map();
  assistantIdentity;
  constructor(r) {
    if (typeof r?.uiIframeSrc != "string" || r.uiIframeSrc.trim() === "")
      throw new TypeError("uiIframeSrc is required");
    const o = r.variables && typeof r.variables == "object" && !Array.isArray(r.variables) ? { ...r.variables } : {};
    this.options = {
      ...r,
      uiIframeSrc: r.uiIframeSrc.trim(),
      variables: o
    }, this.assistantIdentity = rs(r), this.bellhop = new Ji(), this.signalClient = new Ho(), this.signalClient.connect(r.signalServerUrl ? r.signalServerUrl : this.signalServerUrl, {
      token: r.token
    }), this.signalClient.on("message", (a) => {
      const d = document.getElementById("agent-sdk-unread-count"), y = document.getElementById("agent-sdk-ui-iframe");
      if (!d || !y) return;
      const w = JSON.parse(a);
      w.signal === "message.unread" && (d.textContent = w.data.total, this.options.variables.unreadMessages = w.data.counters, y.style.display === "none" ? (w.data.total == 0 ? d.style.display = "none" : d.style.display = "block", Number(w.data.total) && this.showButton()) : y.style.display === "block" && (this.showIframe(), this.filterReadMessage()));
    });
  }
  getDeviceType() {
    const r = navigator.userAgent.toLowerCase(), o = /(ipad|tablet|playbook|silk)|(android(?!.*mobile))/i.test(r);
    return /mobile|android|iphone|ipod|blackberry|windows phone/i.test(r) || o ? "H5" : "PC";
  }
  filterReadMessage() {
    const r = document.getElementById("agent-sdk-unread-count");
    r && (this.options.variables.unreadMessages = this.options.variables.unreadMessages.filter((o) => o.domainId !== this.options.variables.chatMetadata.domainId), this.options.variables.unreadMessages.length === 0 ? r.style.display = "none" : (r.style.display = "block", r.textContent = this.options.variables.unreadMessages.length));
  }
  on(r, o) {
    this.events.has(r) || this.events.set(r, []), this.events.get(r).push(o);
  }
  emit(r, o) {
    const a = this.events.get(r);
    a && a.forEach((d) => d(o));
  }
  off(r, o) {
    const a = this.events.get(r);
    a && this.events.set(r, a.filter((d) => d !== o));
  }
  setVariable(r, o) {
    this.options.variables[r] = o;
  }
  setChatMetadata(r) {
    this.setVariable("chatMetadata", r);
  }
  addShortcut(r, o) {
    const a = this.shortcutList.findIndex((d) => d.key === r);
    a >= 0 ? this.shortcutList[a].content = o : this.shortcutList.push({ key: r, content: o });
  }
  removeShortcut(r) {
    const o = this.shortcutList?.findIndex((a) => a.key === r) ?? -1;
    o !== -1 && this.shortcutList.splice(o, 1);
  }
  boot() {
    ts(this), es(this), $o(this, this.assistantIdentity);
    const r = document.getElementById("agent-sdk-ui-iframe");
    r && (this.bellhop.connect(r), this.bellhop.send("init", {
      apiBaseUrl: this.options.apiBaseUrl,
      deviceType: this.getDeviceType(),
      token: this.options.token,
      shortcutList: this.shortcutList,
      variables: this.options.variables,
      assistantName: this.assistantIdentity.name,
      assistantAvatar: this.assistantIdentity.avatar
    }), this.bellhop.on("hideIframe", () => {
      this.hideIframe();
    }), this.bellhop.on("clickLink", (o) => {
      this.emit("clickLink", o.data);
    }));
  }
  shutdown() {
    const r = document.getElementById("agent-sdk-ui-iframe"), o = document.getElementById("agent-sdk-floating-button"), a = document.getElementById("agent-sdk-floating-reminder");
    !r || !o || !a || (r.remove(), o.remove(), a.remove());
  }
  showIframe(r) {
    const o = document.getElementById("agent-sdk-ui-iframe"), a = document.getElementById("agent-sdk-floating-reminder");
    o && a && (a.style.display = "none", o.style.display = "block", this.options.variables?.unreadMessages && this.options.variables?.unreadMessages.filter((d) => d.domainId === this.options.variables.chatMetadata.domainId).length > 0 ? (this.filterReadMessage(), this.bellhop.send("showIframe", {
      loadUnreadMessages: !0,
      chatMessage: r || null
    })) : this.bellhop.send("showIframe", {
      loadUnreadMessages: !1,
      chatMessage: r || null
    }), this.showButton());
  }
  hideIframe() {
    const r = document.getElementById("agent-sdk-ui-iframe");
    if (!r) return;
    const o = document.getElementById("agent-sdk-floating-reminder");
    o && (r.style.display = "none", o.style.display = "none", this.hideButton());
  }
  showButton(r = !0) {
    const o = document.getElementById("agent-sdk-floating-button");
    if (!o) return;
    r ? o.style.transition = "transform 0.3s" : o.style.transition = "", o.classList.add("clicked"), o.style.opacity = "1";
    const a = window.innerWidth, d = o.offsetWidth;
    (parseFloat(o.style.right) || 0 - d / 2) < a / 2 ? o.style.transform = `translateX(-${this.options?.right ? this.options.right + d / 2 : 20 + d / 2}px)` : o.style.transform = `translateX(${this.options?.right ? this.options.right + d / 2 : 20 + d / 2}px)`;
  }
  hideButton(r = !0) {
    const o = document.getElementById("agent-sdk-floating-button");
    o && (r ? o.style.transition = "transform 0.3s" : o.style.transition = "", o.classList.remove("clicked"), o.style.transform = "", o.style.opacity = "60%");
  }
  chat(r, o) {
    const a = {
      content: r,
      workflow: o
    };
    this.showIframe(a);
  }
  async showReminder(r) {
    this.showButton();
    const o = document.querySelector(".agent-sdk-floating-reminder"), a = document.querySelector(".agent-sdk-floating-reminder .title"), d = document.querySelector(".agent-sdk-floating-reminder .content"), y = document.querySelector(".agent-sdk-floating-reminder .close"), w = document.querySelector(".agent-sdk-floating-reminder button");
    o && a && d && y && w && (y.style.display = "block", a.style.display = "none", d.style.display = "none", w.style.display = "none", o.style.display = "flex", r?.title && (a.style.display = "block", a.textContent = r.title), r?.content && (d.style.display = "block", d.textContent = r.content, a.style.display === "block" && (d.style.marginTop = "8px")), r?.buttonContent && (w.style.display = "block", (a.style.display === "block" || d.style.display === "block") && (w.style.marginTop = "8px"), r.buttonContent === "plan.generate" ? (w.textContent = "制定学习计划", w.addEventListener("click", () => {
      this.chat("制定学习计划", null);
    })) : r.buttonContent === "teacher.question" && (w.textContent = "立即解惑", w.addEventListener("click", () => {
      this.chat(r?.chatContent, r?.workflow);
    }))), r.duration && r.duration > 0 ? (y.style.display = "none", setTimeout(() => {
      this.hideReminder(), this.hideButton();
    }, r.duration)) : y.style.display = "block");
  }
  hideReminder() {
    const r = document.getElementById("agent-sdk-floating-reminder");
    r && (r.style.display = "none", this.hideButton());
  }
}
export {
  ss as default
};
