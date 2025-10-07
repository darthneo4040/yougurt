import pandas as pd
import requests
import yaml

def load_config(config_path="config.yaml"):
    """Cargar configuración desde archivo YAML"""
    with open(config_path, "r") as f:
        return yaml.safe_load(f)

def analyze_data(file_path, questions):
    # Cargar y procesar datos
    data = pd.read_excel(file_path)
    resumen = data.describe().to_string()
    
    # Configurar API
    config = load_config()
    api_url = config['api']['url']
    headers = {"Content-Type": "application/json"}
    
    # Construir el prompt
    system_msg = "Eres un analista de datos experto en la industria de yogurt. Analiza los siguientes datos:"
    user_content = f"Datos estadísticos:\n{resumen}\n\nPreguntas a responder:\n{questions}"
    
    payload = {
        "model": config['api']['model'],
        "messages": [
            {"role": "system", "content": system_msg},
            {"role": "user", "content": user_content}
        ],
        "temperature": 0.5,
        "max_tokens": 1000
    }
    
    try:
        response = requests.post(api_url, headers=headers, json=payload, timeout=30)
        response.raise_for_status()
        return response.json()["choices"][0]["message"]["content"]
    
    except requests.exceptions.RequestException as e:
        return f"Error en la conexión: {str(e)}"
    except Exception as e:
        return f"Error procesando la respuesta: {str(e)}"

if __name__ == "__main__":
    # Configuración
    preguntas = """1. ¿Cuáles son las tendencias de ventas?
2. ¿Factores correlacionados con producción?
3. Recomendaciones para ventas de verano."""
    
    # Ejecutar análisis
    resultado = analyze_data("yogurt_data.xlsx", preguntas)
    
    # Mostrar resultados
    print("=== Análisis de Datos ===")
    print(resultado)