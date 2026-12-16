"""Time local guest responses one at a time. Does not benchmark concurrent capacity."""
import http.client
import json
from statistics import median, quantiles
from time import perf_counter, sleep

PAGES = ("/", "/spaces", "/newsletters", "/discussions", "/api/v1/meta/locales")
SAMPLES = 25


def measure(path):
    client = http.client.HTTPConnection("localhost", 8000, timeout=10)
    try:
        start = perf_counter()
        client.request("GET", path)
        response = client.getresponse()
        data = response.read()
        milliseconds = (perf_counter() - start) * 1000
        if response.status != 200:
            raise RuntimeError(f"{path} returned {response.status}")
        if path.startswith("/api/"):
            assert json.loads(data)["locales"]
        else:
            assert b"Rede Livre" in data and b"Warning:" not in data
        return milliseconds
    finally:
        client.close()


if __name__ == "__main__":
    results = {page: [] for page in PAGES}
    for run in range(SAMPLES + 1):
        for page in PAGES:
            elapsed = measure(page)
            if run:
                results[page].append(elapsed)
            sleep(0.25)
    print(f"Local HTTP, {SAMPLES} sequential samples per route after warm-up, no browser assets")
    for route, values in results.items():
        p95 = quantiles(values, n=20, method="inclusive")[-1]
        print(f"{route:24} median {median(values):6.1f} ms  p95 {p95:6.1f} ms")
