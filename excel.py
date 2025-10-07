import pandas as pd
import numpy as np
from datetime import datetime

# Configurar semilla para reproducibilidad
np.random.seed(42)

# Crear rango de fechas
fechas = pd.date_range(start='2021-01-01', end='2023-12-31', freq='D')

# Inicializar DataFrame con índice de fechas
data = pd.DataFrame(index=fechas)
data.index.name = 'Fecha'

# Generar datos con patrones estacionales
def generar_datos_sinteticos(df):
    # Variables base
    dias = len(df)
    tendencia = np.linspace(1, 1.3, dias)  # Tendencia de crecimiento del 30% en 3 años
    
    # Producción (kg)
    estacionalidad = 0.3 * np.sin(2 * np.pi * (df.index.dayofyear / 365))  # Estacionalidad anual
    df['Producción_kg'] = (800 * tendencia * (1 + estacionalidad + np.random.normal(0, 0.1, dias))).astype(int)
    
    # Recursos (con mejoras de eficiencia progresivas)
    df['Leche_usada'] = (df['Producción_kg'] * (0.7 - 0.05 * tendencia) + np.random.normal(0, 50, dias)).astype(int)
    df['Azucar_usada'] = (df['Producción_kg'] * (0.1 - 0.01 * tendencia) + np.random.normal(0, 10, dias)).astype(int)
    
    # Horas de trabajo (mejora de productividad)
    df['Horas_trabajo'] = (10 + 2 * np.sin(2 * np.pi * df.index.dayofweek / 7) + np.random.normal(0, 1, dias)).astype(int)
    
    # Ventas (con estacionalidad semanal y tendencia)
    estacionalidad_ventas = 0.4 * (df.index.dayofweek == 5) + 0.3 * (df.index.dayofweek == 4)  # Viernes y sábados altos
    df['Ventas'] = (df['Producción_kg'] * (0.85 + 0.05 * tendencia + estacionalidad_ventas + np.random.normal(0, 0.05, dias))).astype(int)
    
    # Costos (relacionado con recursos y productividad)
    df['Costos'] = (df['Leche_usada'] * 2.5 + df['Azucar_usada'] * 1.8 + df['Horas_trabajo'] * 45 + np.random.normal(0, 100, dias)).astype(int)
    
    # Clientes (patrón semanal y crecimiento)
    df['Clientes_visitantes'] = (150 * tendencia * (1 + 0.3 * (df.index.dayofweek >= 4)) + np.random.poisson(30, dias)).astype(int)
    
    # Defectos (mejora de calidad con el tiempo)
    df['Yogurt_defectuoso'] = (df['Producción_kg'] * (0.03 - 0.005 * tendencia) * (1 + 0.5 * (np.random.rand(dias) > 0.95))).astype(int)
    
    return df

# Generar datos
data = generar_datos_sinteticos(data)

# Añadir eventos especiales (Navidad, verano)
#navidad = data.index.month(12) & data.index.day.between(15, 31)
#erano = data.index.month.between(6, 8)
#data.loc[navidad, 'Ventas'] *= 1.4
#data.loc[verano, 'Clientes_visitantes'] *= 1.2

# Limitar valores mínimos
for col in ['Producción_kg', 'Ventas', 'Clientes_visitantes']:
    data[col] = data[col].clip(lower=0)

# Resetear índice para guardar la fecha como columna
data = data.reset_index()

# Guardar en Excel
data.to_excel('yogurt_data.xlsx', index=False, engine='openpyxl')

print("✅ Archivo 'yogurt_data.xlsx' generado con éxito!")
print(f"📅 Datos desde: {data['Fecha'].min().date()} hasta {data['Fecha'].max().date()}")
print(f"📊 Total de registros: {len(data)}")
print("\nEjemplo de datos:")
print(data.head(3))