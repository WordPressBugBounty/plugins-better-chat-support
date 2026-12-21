/**
 * Table of contents
 * -----------------------------------
 * 01.CURRENT TIME
 * 02.OPEN BUTTON
 * 03.CHECK AVAILABILITY
 * 04.GET WEEK DAY
 * 05.MULTI USER AVAILABILITY
 * 06.MULTI USER SEARCH
 * 07.BUTTONS AVAILABILITY
 * 08.SINGLE CHAT AVAILABILITY
 * DARK VERSION
 * -----------------------------------
 */

(function () {
"use strict";
let mSupport = document.querySelectorAll(".mSupport");
let mSupportMulti = document.querySelectorAll(".mSupport-multi");
let noBubble = document.querySelector(".no_bubble");
let mSupportBubble = document.querySelectorAll(".mSupport-bubble");
let currentTime = document.querySelector(".current-time");
let mSupportUserAvailability = document.querySelectorAll(
  ".mSupportUserAvailability",
);
let mSupportSendMessage = document.querySelector(".mSupport__send-message");
let mSupportMultiPopupContent = document.querySelector(
  ".mSupport-multi__popup--content",
);
let user = document.querySelector(".user");

/******************** 01.CURRENT TIME  ********************/

let today = new Date();
if (currentTime !== null) {
  // Zero-pad so 16:02:05 doesn't render as 16:2:5.
  const pad = (n) => String(n).padStart(2, "0");
  currentTime.innerText =
    pad(today.getHours()) + ":" + pad(today.getMinutes()) + ":" + pad(today.getSeconds());
}
/******************** 02.OPEN BUTTON  ********************/
const openChatBtn = () => {
  mSupport.forEach((item) => {
    item.classList?.toggle("mSupport-show");
  });
  mSupportMulti.forEach((item) => {
    item.classList?.toggle("mSupport-show");
  });
};
mSupportBubble.forEach((item) => {
  if (!noBubble) {
    item.addEventListener("click", openChatBtn);
  }
});

if (alternativeMSupportBubble.length > 0) {
  const elements = document.querySelectorAll(alternativeMSupportBubble);
  elements.forEach((item) => {
    if (!noBubble) {
      item.addEventListener("click", openChatBtn);
    }
  });
}

/******************** 02b.HEADER CLOSE BUTTON  ********************/
document.querySelectorAll(".mSupport-popup-close").forEach((item) => {
  item.addEventListener("click", (e) => {
    e.preventDefault();
    [...mSupport, ...mSupportMulti].forEach((el) =>
      el.classList.remove("mSupport-show"),
    );
  });
});

/******************** AUTO OPEN POPUP  ********************/
(function () {
  const bubbles = document.querySelectorAll(
    ".mSupport[data-auto-open-timeout], .mSupport-multi[data-auto-open-timeout]"
  );
  bubbles.forEach((bubble) => {
    const ms = parseInt(bubble.getAttribute("data-auto-open-timeout"), 10);
    if (!isNaN(ms) && ms > 0) {
      setTimeout(() => bubble.classList.add("mSupport-show"), ms);
    }
  });
})();

/******************** 03.CHECK AVAILABILITY  ********************/
// Current weekday (0 = Sunday) and seconds since midnight in `timezone`
// (an IANA name such as "Asia/Dhaka"), using the browser's Intl API.
// An empty or unknown timezone falls back to the visitor's local time.
const WEEKDAYS = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
function now_in(timezone) {
  const d = new Date();
  if (timezone) {
    try {
      const parts = {};
      new Intl.DateTimeFormat("en-US", {
        timeZone: timezone,
        weekday: "short",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hourCycle: "h23",
      })
        .formatToParts(d)
        .forEach((p) => (parts[p.type] = p.value));
      return {
        day: WEEKDAYS[parts.weekday],
        secs: (+parts.hour % 24) * 3600 + +parts.minute * 60 + +parts.second,
      };
    } catch (e) {
      // Unknown timezone: use local time below.
    }
  }
  return { day: d.getDay(), secs: d.getHours() * 3600 + d.getMinutes() * 60 + d.getSeconds() };
}

// "HH:mm" → seconds since midnight, or null if it doesn't parse.
function hhmm_to_secs(value) {
  const m = /^\s*(\d{1,2}):(\d{2})/.exec(value || "");
  return m ? +m[1] * 3600 + +m[2] * 60 : null;
}

// `available` maps day names to "HH:mm-HH:mm" ranges. Times are in the
// same timezone as `now`. A start time exactly equal to now counts as not yet open.
function is_available(available, now) {
  let is_available = false;
  let almost_available = false;
  for (let key in available) {
    if (available.hasOwnProperty(key) && get_day_of_week(key) === now.day) {
      const range = String(available[key]).split("-");
      const start = hhmm_to_secs(range[0]);
      const end = hhmm_to_secs(range[1]);
      if (start === null || end === null) continue;
      if (now.secs > start && now.secs < end) {
        is_available = true;
      } else if (now.secs < start) {
        almost_available = true;
      }
    }
  }
  return { is_available: is_available, almost_available: almost_available };
}

/******************** 04.GET WEEK DAY  ********************/
function get_day_of_week(name) {
  name = name.toLowerCase();
  if (name == "sunday") {
    return 0;
  } else if (name == "monday") {
    return 1;
  } else if (name == "tuesday") {
    return 2;
  } else if (name == "wednesday") {
    return 3;
  } else if (name == "thursday") {
    return 4;
  } else if (name == "friday") {
    return 5;
  } else if (name == "saturday") {
    return 6;
  }
}

/******************** 05.MULTI USER AVAILABILITY  ********************/
const searchInfo = mSupportMultiPopupContent?.getAttribute("data-search");
const isGrid = document
  .querySelector(".mSupport-multi")
  ?.classList.contains("mSupport-grid");

if (mSupportUserAvailability !== undefined) {
  if (searchInfo === "true") {
    mSupportMultiPopupContent.classList.add("mSupport-search");
  }
  if (mSupportUserAvailability.length > 3 && !isGrid) {
    mSupportMultiPopupContent.classList.add("mSupport-scroll");
  }
  if (mSupportUserAvailability.length > 4 && isGrid) {
    mSupportMultiPopupContent.classList.add("mSupport-scroll");
  }
  mSupportUserAvailability.forEach((item) => {
    const availableTimes = item.getAttribute("data-useravailability");
    const timezone = item.getAttribute("data-timezone");
    let now = now_in(timezone);
    let available = is_available(JSON.parse(availableTimes), now);

    if (available.is_available || availableTimes == null) {
      mSupportUserAvailability.forEach((item) => {
        const availableTime = item.getAttribute("data-useravailability");
        if (availableTime === availableTimes) {
          item.classList.add("avatar-active");
          item.classList.remove("avatar-inactive");
        }
      });
    } else {
      mSupportUserAvailability.forEach((item) => {
        const availableTime = item.getAttribute("data-useravailability");
        if (availableTime === availableTimes) {
          item.classList.add("avatar-inactive");
          item.setAttribute("disabled", "");
          item.classList.remove("avatar-active");
        }
      });
    }
  });
}
/******************** 06.MULTI USER SEARCH  ********************/
function searchUser() {
  var searchKeyword, i, txtValue;
  let input = document.getElementById("search-input");
  let filter = input.value.toUpperCase();
  let multiUser = document.getElementById("multi-user");
  let user = multiUser.getElementsByClassName("user");

  for (i = 0; i < user.length; i++) {
    searchKeyword = user[i].getElementsByClassName("user__info--name")[0];
    txtValue = searchKeyword.textContent || searchKeyword.innerText;
    if (txtValue.toUpperCase().indexOf(filter) > -1) {
      user[i].style.display = "";
    } else {
      user[i].style.display = "none";
    }
  }
}

/******************** 07.BUTTONS AVAILABILITY  ********************/
let mSupportButtons = document.querySelectorAll(".mSupportButtons");
if (mSupportButtons !== undefined) {
  mSupportButtons.forEach((item) => {
    const availableTimes = item.getAttribute("data-btnavailablety");
    const timezone = item.getAttribute("data-timezone");
    let now = now_in(timezone);
    let available = is_available(JSON.parse(availableTimes), now);

    if (available.is_available) {
      mSupportButtons.forEach((item) => {
        const availableTime = item.getAttribute("data-btnavailablety");
        if (availableTime === availableTimes) {
          item.classList.add("avatar-active");
          item.classList.remove("avatar-inactive");
        }
      });
    } else {
      mSupportButtons.forEach((item) => {
        const availableTime = item.getAttribute("data-btnavailablety");
        if (availableTime === availableTimes) {
          item.classList.add("avatar-inactive");
          item.classList.remove("avatar-active");
        }
      });
    }
  });
}

/******************** 08.SINGLE CHAT AVAILABILITY  ********************/
const chatAvailability = document.querySelector(".chat-availability");
const subtitleEl = document.querySelector(".info__title");
const mSupport_agent = document.querySelector(".mSupport_agent");

if (chatAvailability) {
  const chatAvailableTime = chatAvailability.getAttribute("data-availability");
  if (chatAvailableTime !== undefined) {
    const timezone = chatAvailability.getAttribute("data-timezone");
    let now = now_in(timezone);
    let available = is_available(JSON.parse(chatAvailableTime), now);

    if(mSupport_agent) {
      if (!available.is_available) {
        subtitleEl.textContent = subtitleEl.getAttribute("data-offline");
      } else {
        subtitleEl.textContent = subtitleEl.getAttribute("data-online");
      }
    }

    if (available.is_available || chatAvailableTime == null) {
      chatAvailability.classList.add("avatar-active");
      chatAvailability.classList.remove("avatar-inactive");
    } else {
      chatAvailability.classList.add("avatar-inactive");
      chatAvailability.classList.remove("avatar-active");
    }
  }
}

window.searchUser = searchUser;
})();
