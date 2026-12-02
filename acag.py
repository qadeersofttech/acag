
import requests
from html.parser import HTMLParser

# =====================================
# USER CREDENTIALS
# =====================================

CNIC = "3110594919916"
PASSWORD = "Acag@786"
OTP = ""

# =====================================
# CONFIGURATION
# =====================================

BASE_URL = "https://acag.punjab.gov.pk"
LOGIN_URL = BASE_URL + "/Login.aspx"

session = requests.Session()

session.headers.update({
    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36",
    "Accept": "text/html,application/xhtml+xml,*/*"
})


# =====================================
# EXTRACT ASP.NET HIDDEN FIELDS
# =====================================

class HiddenFieldParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.fields = {}

    def handle_starttag(self, tag, attrs):
        if tag.lower() == "input":
            attrs = dict(attrs)

            if attrs.get("type", "").lower() == "hidden":
                name = attrs.get("name")
                value = attrs.get("value", "")

                if name:
                    self.fields[name] = value


# =====================================
# STEP 1: GET LOGIN PAGE
# =====================================

print("[1] Fetching login page...")

response = session.get(LOGIN_URL, timeout=30)
response.raise_for_status()

with open("login.html", "w", encoding="utf-8") as f:
    f.write(response.text)

print("[+] Login page downloaded.")


# =====================================
# STEP 2: EXTRACT VIEWSTATE VALUES
# =====================================

parser = HiddenFieldParser()
parser.feed(response.text)

viewstate = parser.fields.get("__VIEWSTATE")
viewstate_generator = parser.fields.get("__VIEWSTATEGENERATOR")
eventvalidation = parser.fields.get("__EVENTVALIDATION")

if not all([viewstate, viewstate_generator, eventvalidation]):
    raise RuntimeError("Required ASP.NET hidden fields are missing.")

print("[+] Hidden fields extracted:")
print("[+] VIEWSTATE found")
print("[+] VIEWSTATEGENERATOR:", viewstate_generator)
print("[+] EVENTVALIDATION found")


# =====================================
# STEP 3: PREPARE LOGIN DATA
# =====================================

data = {
    "__EVENTTARGET": "ctl00$MainContent$btnLogin",
    "__EVENTARGUMENT": "",
    "__VIEWSTATE": viewstate,
    "__VIEWSTATEGENERATOR": viewstate_generator,
    "__EVENTVALIDATION": eventvalidation,

    "ctl00$WebAPIPath": "https://acagapi.punjab.gov.pk/",
    "ctl00$MainContent$txtCNICNo": CNIC,
    "ctl00$MainContent$txtpassword": PASSWORD,
    "ctl00$MainContent$txtOTP": OTP,
}


# =====================================
# STEP 4: SUBMIT LOGIN REQUEST
# =====================================

headers = {
    "Content-Type": "application/x-www-form-urlencoded",
    "Origin": BASE_URL,
    "Referer": LOGIN_URL,
    "Accept": "text/html,application/xhtml+xml,*/*"
}

print("[2] Submitting login request...")

login_response = session.post(
    LOGIN_URL,
    data=data,
    headers=headers,
    timeout=30
)

print("[+] HTTP Status:", login_response.status_code)
print("[+] Final URL:", login_response.url)


# =====================================
# STEP 5: SAVE SERVER RESPONSE
# =====================================

with open("login_response.html", "w", encoding="utf-8") as f:
    f.write(login_response.text)

print("[+] Response saved: login_response.html")

print("[+] Session cookies saved in memory.")
print("[+] Process completed.")
