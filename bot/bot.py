#!/usr/bin/env python3
import os
import time
import threading
from flask import Flask, render_template_string, request
from selenium import webdriver
from selenium.webdriver.firefox.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import Select, WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
from selenium.common.exceptions import NoSuchElementException, TimeoutException

WEB_PANEL_URL = os.getenv('WEB_PANEL_URL', 'http://web:80')
BOT_INTERFACE_PORT = int(os.getenv('BOT_INTERFACE_PORT', 7000))
TRANSFER_AMOUNT = int(os.getenv('TRANSFER_AMOUNT', 5000))

ADMIN_LOGIN = os.getenv('ADMIN_USER', 'admin')
ADMIN_PASSWORD = os.getenv('ADMIN_PASS', 'admin123')

# Flask интерфейс
app = Flask(__name__)
last_link = None

HTML_TEMPLATE = '''
<!DOCTYPE html>
<html>
<head>
	<title>Канал общения с ботом</title>
</head>
<body>
	<h2>Введите ссылку боту</h2>
	<p>Бот (администратор банка) перейдёт по вашей ссылке и выполнит действия на странице.</p>
	<form method="POST">
		<textarea name="user_message" rows="4" placeholder="Пример: http://localhost:8000/exploit.html" required></textarea>
		<br>
		<input type="text" name="attacker_user" placeholder="Ваш логин (кому перевести)" required>
		<br>
		<button type="submit">Отправить</button>
	</form>
	{% if response %}
	<div class="resp">{{ response }}</div>
	{% endif %}
</body>
</html>
'''

@app.route('/', methods=['GET', 'POST'])
def index():
	global last_link
	response = None

	if request.method == 'POST':
		user_message = request.form.get('user_message', '').strip()
		attacker_user = request.form.get('attacker_user', '').strip()
		if user_message and attacker_user:
			last_link = (user_message, attacker_user)
			response = f"Ссылка принята. Перевод будет на: {attacker_user}"
		else:
			response = "Ошибка: пустое сообщение."

	return render_template_string(HTML_TEMPLATE, response=response)

def run_flask():
	app.run(host='0.0.0.0', port=BOT_INTERFACE_PORT, debug=False, use_reloader=False)

# Selenium бот
def setup_driver():
	firefox_options = Options()
	firefox_options.add_argument("--headless")
	firefox_options.add_argument("--no-sandbox")
	firefox_options.add_argument("--disable-dev-shm-usage")
	firefox_options.add_argument("--width=1920")
	firefox_options.add_argument("--height=1080")

	firefox_options.set_preference("dom.webdriver.enabled", False)
	firefox_options.set_preference("useAutomationExtension", False)
	firefox_options.set_preference("security.warn_submit_insecure", False)
	firefox_options.set_preference("security.warn_submit_insecure.show_once", False)

	driver = webdriver.Firefox(options=firefox_options)
	return driver

def admin_login(driver):
	wait = WebDriverWait(driver, 5)
	try:
		username = wait.until(EC.presence_of_element_located((By.NAME, "username")))
		username.clear()
		username.send_keys(ADMIN_LOGIN)
		driver.find_element(By.NAME, "password").send_keys(ADMIN_PASSWORD)
		driver.find_element(By.XPATH, "//button[@type='submit']").click()
		time.sleep(1)
		print("Вход под админом")
	except Exception as e:
		print(f"Ошибка логина: {e}")

def process_exploit(driver, exploit_url, attacker_user):
	try:
		driver.get(exploit_url)
		time.sleep(3)

		iframes = driver.find_elements(By.TAG_NAME, "iframe")
		print(iframes)

		driver.switch_to.frame(0)

		admin_login(driver)

		wait = WebDriverWait(driver, 5)

		select_element = wait.until(EC.presence_of_element_located((By.NAME, "to")))
		select = Select(select_element)
		select.select_by_value(attacker_user)

		amount_input = driver.find_element(By.NAME, "amount")
		amount_input.clear()
		amount_input.send_keys(str(TRANSFER_AMOUNT))

		transfer_button = driver.find_element(By.XPATH, "//button[@type='submit' and contains(@class,'transfer-btn')]")
		transfer_button.click()

		driver.switch_to.default_content()
		time.sleep(1)
		print(f"Перевод {TRANSFER_AMOUNT} -> {attacker_user} выполнен")
	except TimeoutException:
		print("Таймаут, форма перевода не найдена в iframe")
	except NoSuchElementException as e:
		print(f"Элемент не найден: {e}")
	except Exception as e:
		print(f"Ошибка эксплойта: {e}")

if __name__ == '__main__':
	flask_thread = threading.Thread(target=run_flask, daemon=True)
	flask_thread.start()

	driver = setup_driver()

	try:
		while True:
			try:
				link = last_link
				last_link = None

				if link:
					exploit_url, attacker_user = link
					process_exploit(driver, exploit_url, attacker_user)

			except Exception as e:
				print(f"Неожиданная ошибка: {e}")

			time.sleep(3)

	except KeyboardInterrupt:
		pass
	finally:
		driver.quit()